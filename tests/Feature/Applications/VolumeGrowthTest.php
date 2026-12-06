<?php

use App\AdditionalStorage;
use App\AppInstance;
use App\Console\Calls\CheckVolumeUsage;
use App\Services\AppInstance\AppStorageService;
use App\Support\Volumes\VolumeSizing;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\NodeStats;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * A volume that follows the quota is asked to be bigger while the app runs, when its claim is running short of
 * free space or is below what the app is guaranteed, and never past what the subscription allows
 * (docs/volume-sizing-plan.md, phase 2).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// A Nextcloud guaranteed 40 Gi, that has bought 160 Gi more, with the claim 'nc-data' of the given size, holding $used Gi
function growingApp(float $used, string $requested, bool $refuse = false, array $extra = []): array
{
    [$app_instance, $server] = NodeStats::app(
        ['nc-data', 'nc-mariadb-0'],
        [
            ['claim' => 'nc-data', 'usedBytes' => NodeStats::gi($used), 'capacityBytes' => NodeStats::gi(40)],
            ['claim' => 'nc-mariadb-0', 'usedBytes' => NodeStats::gi(7.9), 'capacityBytes' => NodeStats::gi(8)],
        ],
        $extra,
        ['nc-data' => $requested, 'nc-mariadb-0' => '8Gi'],
        $refuse,
    );

    $plan = $app_instance->plan;
    $plan->forceFill(['settings' => array_replace_recursive($plan->settings, ['base' => ['storage' => 40]])])->save();
    (new AdditionalStorage)->forceFill(['organization_id' => $app_instance->organization_id, 'app_instance_id' => $app_instance->id, 'entity' => 'group', 'name' => 'extra', 'quantity' => 160])->save();

    return [$app_instance->fresh(), $server];
}

function patched(string $claim): Closure
{
    return fn (Request $request) => $request->method() === 'PATCH' && str_contains($request->url(), "/persistentvolumeclaims/{$claim}");
}

it('has the sizing numbers in its config', function () {
    expect(VolumeSizing::fromConfig()->headroom(100))->toBe(15);
});

it('grows a claim that is running short of free space', function () {
    [$app_instance, $server] = growingApp(38, '40Gi');

    (new CheckVolumeUsage)->server($server);

    Http::assertSent(fn (Request $request) => patched('nc-data')($request) && $request['spec']['resources']['requests']['storage'] === '50Gi');
    $app_instance = $app_instance->fresh();
    expect($app_instance->setting('volumes.data.size'))->toBe(50)
        ->and($app_instance->setting('volumes.data.claim_problem'))->toBeNull();
});

it('leaves a claim that has room alone', function () {
    [, $server] = growingApp(10, '40Gi');

    (new CheckVolumeUsage)->server($server);

    Http::assertNotSent(patched('nc-data'));
});

it('brings a claim up to what the app is guaranteed', function () {
    [, $server] = growingApp(5, '20Gi');

    (new CheckVolumeUsage)->server($server);

    Http::assertSent(fn (Request $request) => patched('nc-data')($request) && $request['spec']['resources']['requests']['storage'] === '40Gi');
});

it('never asks for more than the subscription allows', function () {
    // More is used than the subscription allows, so what the claim is asked for is what it allows
    [$app_instance, $server] = growingApp(5000, '40Gi');
    $ceiling = (new AppStorageService($app_instance))->calculateTotalAppStorage();

    (new CheckVolumeUsage)->server($server);

    Http::assertSent(fn (Request $request) => patched('nc-data')($request) && $request['spec']['resources']['requests']['storage'] === "{$ceiling}Gi");
    expect($app_instance->fresh()->setting('volumes.data.size'))->toBe($ceiling);
});

it('does not keep a size the cluster refused, and says so', function () {
    [$app_instance, $server] = growingApp(38, '40Gi', refuse: true);

    (new CheckVolumeUsage)->server($server);

    $app_instance = $app_instance->fresh();
    expect($app_instance->setting('volumes.data.size'))->toBeNull()
        ->and($app_instance->setting('volumes.data.claim_problem'))->toContain('could not be grown');
});

it('leaves a volume that has a size of its own alone', function () {
    [, $server] = growingApp(10, '40Gi', extra: ['mariadb' => ['enabled' => true]]);

    (new CheckVolumeUsage)->server($server);

    Http::assertNotSent(patched('nc-mariadb-0'));
});

it('guarantees the base storage, and counts all the rest in what it allows', function () {
    [$app_instance] = growingApp(1, '40Gi');
    $storage = new AppStorageService($app_instance);

    expect($storage->guaranteedStorage())->toBe(40)
        ->and($storage->calculateTotalAppStorage())->toBeGreaterThanOrEqual(200);
});

it('guarantees an app that lives in its parent\'s volume nothing, and adds it to the parent\'s allowance only', function () {
    $hub = Fixtures::instance('nextcloud');
    $guaranteed = (new AppStorageService($hub))->guaranteedStorage();
    $alone = (new AppStorageService($hub))->calculateTotalAppStorage();

    $child = Fixtures::instance('nextcloud');
    $child->forceFill(['parent_id' => $hub->id])->save();
    $child->plan->forceFill(['settings' => [...$child->plan->settings, 'server_type' => 'shared']])->save();
    $child = AppInstance::find($child->id);

    expect((new AppStorageService($child))->guaranteedStorage())->toBe(0)
        ->and((new AppStorageService($hub->fresh()))->guaranteedStorage())->toBe($guaranteed)
        ->and((new AppStorageService($hub->fresh()))->calculateTotalAppStorage())->toBeGreaterThan($alone);
});
