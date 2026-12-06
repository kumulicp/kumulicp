<?php

use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Integrations\ServerManagers\Rancher\Support\RancherApiClient;
use App\Integrations\ServerManagers\Rancher\Support\RancherCredentialContext;
use App\OrgServer;
use App\Server;
use App\Updates\Aspects\ReleaseAspect;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * A claim a chart is given is not made by the chart, so it is grown before a release when the volume should be
 * bigger (docs/volumes-and-settings-plan.md, R4).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// A Nextcloud on a 30Gi quota, using the claim 'restored-data', on a Kubernetes server
function claimedApp(array $volume = []): array
{
    $app_instance = Fixtures::instance('nextcloud', settings: [
        'storage_quota' => 30,
        'volumes' => ['data' => ['enabled' => true, 'claim' => 'restored-data', ...$volume]],
    ]);
    $server = Server::factory()->create([
        'interface' => 'kubernetes',
        'address' => 'https://k8s.example.test/',
        'api_key' => 'token',
        'api_secret' => 'secret',
        'settings' => ['k8s_auth_type' => 'bearer_token'],
    ]);
    $org_server = OrgServer::create(['organization_id' => $app_instance->organization_id, 'server_id' => $server->id]);

    return [$app_instance, new ClaimGrowth($app_instance->organization, $org_server)];
}

function claimObject(string $requested, ?string $capacity = null): array
{
    return [
        'kind' => 'PersistentVolumeClaim',
        'metadata' => ['name' => 'restored-data', 'namespace' => 'acme'],
        'spec' => ['resources' => ['requests' => ['storage' => $requested]]],
        'status' => ['capacity' => ['storage' => $capacity ?? $requested]],
    ];
}

it('asks for more when the volume should be bigger than its claim', function () {
    [$app_instance, $growth] = claimedApp();
    Http::fake(fn (Request $request) => $request->method() === 'GET' ? Http::response(claimObject('20Gi')) : Http::response(claimObject('30Gi', '20Gi')));

    $growth->grow($app_instance, 'acme');

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && str_contains($request->url(), '/namespaces/acme/persistentvolumeclaims/restored-data')
        && $request['spec']['resources']['requests']['storage'] === '30Gi');
    expect($app_instance->fresh()->setting('volumes.data.claim_capacity'))->toBe(20)
        ->and($app_instance->fresh()->setting('volumes.data.claim_problem'))->toBeNull();
});

// A pre-made claim: bound to a volume of its own, so the API refuses to change anything but its size
function boundClaim(string $requested): array
{
    return [
        'kind' => 'PersistentVolumeClaim',
        'metadata' => ['name' => 'restored-data', 'namespace' => 'acme', 'resourceVersion' => '7'],
        'spec' => [
            'accessModes' => ['ReadWriteOnce'],
            'resources' => ['requests' => ['storage' => $requested]],
            'storageClassName' => 'longhorn-static',
            'volumeName' => 'restored-data',
            'volumeMode' => 'Filesystem',
        ],
        'status' => ['capacity' => ['storage' => $requested]],
    ];
}

it('keeps what a claim was made with when it asks for more', function () {
    [$app_instance, $growth] = claimedApp();
    Http::fake(fn (Request $request) => $request->method() === 'GET' ? Http::response(boundClaim('20Gi')) : Http::response(boundClaim('30Gi')));

    $growth->grow($app_instance, 'acme');

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && $request['spec']['accessModes'] === ['ReadWriteOnce']
        && $request['spec']['volumeName'] === 'restored-data'
        && $request['spec']['storageClassName'] === 'longhorn-static'
        && $request['spec']['resources']['requests']['storage'] === '30Gi');
});

it('does not clear what a claim was made with when Rancher replaces the whole object', function () {
    [$app_instance, $growth] = claimedApp();
    $server = $growth->server();
    $rancher = new RancherApiClient($server, new RancherCredentialContext($server));
    $growth = new ClaimGrowth($app_instance->organization, $growth->org_server, $rancher);
    Http::fake(fn (Request $request) => $request->method() === 'GET' ? Http::response(boundClaim('20Gi')) : Http::response(boundClaim('30Gi')));

    $growth->grow($app_instance, 'acme');

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request['metadata']['resourceVersion'] === '7'
        && $request['spec']['accessModes'] === ['ReadWriteOnce']
        && $request['spec']['volumeName'] === 'restored-data'
        && $request['spec']['storageClassName'] === 'longhorn-static'
        && $request['spec']['resources']['requests']['storage'] === '30Gi');
    expect($app_instance->fresh()->setting('volumes.data.claim_problem'))->toBeNull();
});

it('never asks for less, and only says what the claim is', function () {
    [$app_instance, $growth] = claimedApp();
    Http::fake(fn (Request $request) => Http::response(claimObject('50Gi')));

    $growth->grow($app_instance, 'acme');

    Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    expect($app_instance->fresh()->setting('volumes.data.claim_capacity'))->toBe(50);
});

it('does not make a claim that is not there, and says so', function () {
    [$app_instance, $growth] = claimedApp();
    Http::fake(fn (Request $request) => Http::response(['kind' => 'Status', 'code' => 404], 404));

    $growth->grow($app_instance, 'acme');

    Http::assertNotSent(fn (Request $request) => in_array($request->method(), ['POST', 'PATCH', 'PUT'], true));
    expect($app_instance->fresh()->setting('volumes.data.claim_problem'))->toContain('restored-data');
});

it('says so when the claim can not be grown, and does not fail', function () {
    [$app_instance, $growth] = claimedApp();
    Http::fake(fn (Request $request) => $request->method() === 'GET'
        ? Http::response(claimObject('20Gi'))
        : Http::response(['kind' => 'Status', 'message' => 'only dynamically provisioned pvc can be resized'], 403));

    $growth->grow($app_instance, 'acme');

    expect($app_instance->fresh()->setting('volumes.data.claim_problem'))->toContain('could not be grown')
        ->and($app_instance->fresh()->setting('volumes.data.claim_capacity'))->toBe(20);
});

it('leaves a volume with no claim to the chart', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);
    [, $growth] = claimedApp();
    Http::fake();

    $growth->grow($app_instance, 'acme');

    Http::assertNothingSent();
});

it('is not part of what the release is given', function () {
    [$app_instance] = claimedApp();
    $before = (new ReleaseAspect)->fingerprint($app_instance);

    $app_instance->updateSetting('volumes.data.claim_capacity', 20);
    $app_instance->updateSetting('volumes.data.claim_problem', 'something');

    expect((new ReleaseAspect)->fingerprint($app_instance->fresh()))->toBe($before);
});

it('reads a size in any unit as whole Gi', function (mixed $quantity, ?int $gi) {
    expect(ClaimGrowth::gibibytes($quantity))->toBe($gi);
})->with([
    ['20Gi', 20], ['1Ti', 1024], ['21474836480', 20], ['20G', 18], ['512Mi', 0], ['lots', null], [null, null],
]);
