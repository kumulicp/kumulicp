<?php

use App\Console\Calls\CheckVolumeUsage;
use App\Services\AppInstance\AppStorageService;
use App\Support\Volumes\Volumes;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\NodeStats;

/**
 * A volume that follows the quota is made with what the app is guaranteed, and grown as it is used, on a server
 * that is moved to `usage` sizing; everywhere else it is made as big as the quota, as it was
 * (docs/volume-sizing-plan.md, phase 3).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// A Nextcloud on a 30 Gi quota, guaranteed 2 Gi by its plan, whose server is sized as given
function sizedApp(?string $server_mode, array $volume = []): array
{
    [$app_instance, $server] = NodeStats::app(['nc-data'], [], ['data' => ['enabled' => true, ...$volume]], ['nc-data' => '10Gi']);

    if ($server_mode !== null) {
        $server->forceFill(['settings' => [...$server->settings, 'volume_sizing' => $server_mode]])->save();
    }

    return [$app_instance->fresh(), $server];
}

function dataVolume($app_instance)
{
    return Volumes::for($app_instance)->get('data');
}

it('makes a volume as big as the quota, until a server is moved to usage sizing', function () {
    [$app_instance] = sizedApp(null);

    expect(dataVolume($app_instance)->sizing())->toBe('quota')
        ->and(dataVolume($app_instance)->size())->toBe(30)
        ->and(dataVolume($app_instance)->sizedByUsage())->toBeFalse();
});

it('makes a new volume with what the app is guaranteed, and at least the initial size', function () {
    [$app_instance] = sizedApp('usage');

    // 2 Gi guaranteed, 10 Gi at least, 30 Gi allowed
    expect(dataVolume($app_instance)->sizedByUsage())->toBeTrue()
        ->and(dataVolume($app_instance)->size())->toBe(10);
});

it('never makes it more than the quota', function () {
    [$app_instance] = sizedApp('usage', []);
    $app_instance->forceFill(['settings' => [...$app_instance->settings, 'storage_quota' => 4]])->save();

    expect(dataVolume($app_instance->fresh())->size())->toBe(4);
});

it('keeps a size it has been grown to, as a claim can not be made smaller', function () {
    [$app_instance] = sizedApp('usage', ['size' => 25]);

    expect(dataVolume($app_instance)->size())->toBe(25);
});

it('leaves a volume that was made before its size was kept sized by the quota', function () {
    [$app_instance] = sizedApp('usage', ['made_at' => '2026-11-01T00:00:00+00:00']);

    expect(dataVolume($app_instance)->sizedByUsage())->toBeFalse()
        ->and(dataVolume($app_instance)->size())->toBe(30);
});

it('lets the volume, or its plan, say otherwise than the server', function () {
    [$app_instance] = sizedApp('usage', ['sizing' => 'quota']);
    expect(dataVolume($app_instance)->size())->toBe(30);

    [$app_instance] = sizedApp('quota', ['sizing' => 'usage']);
    expect(dataVolume($app_instance)->size())->toBe(10);

    [$app_instance] = sizedApp('quota');
    $app_instance->plan->forceFill(['settings' => [...$app_instance->plan->settings, 'volumes' => ['data' => ['sizing' => 'usage']]]])->save();
    expect(dataVolume($app_instance->fresh())->size())->toBe(10);
});

it('says an app is sized by usage only when every volume that follows the quota is', function () {
    [$app_instance] = sizedApp('usage');
    expect(Volumes::for($app_instance)->sizedByUsage())->toBeTrue();

    [$app_instance] = sizedApp('quota');
    expect(Volumes::for($app_instance)->sizedByUsage())->toBeFalse();
});

it('does not have a volume with a size of its own sized by usage', function () {
    [$app_instance] = sizedApp('usage', ['size' => 25]);
    $app_instance->forceFill(['settings' => [...$app_instance->settings, 'volumes' => [...$app_instance->settings['volumes'], 'mariadb' => ['enabled' => true]]]])->save();

    expect(Volumes::for($app_instance->fresh())->get('mariadb')->sizedByUsage())->toBeFalse();
});

// A volume sized by usage that has been running for hours, a plan that guarantees 40 Gi and allows more
function unmeasuredApp(array $volume = []): array
{
    [$app_instance, $server] = sizedApp('usage', ['size' => 10, 'made_at' => now()->subHours(3)->toIso8601String(), ...$volume]);
    $app_instance->plan->forceFill(['settings' => array_replace_recursive($app_instance->plan->settings, ['base' => ['storage' => 40]])])->save();

    return [$app_instance->fresh(), $server];
}

it('gives a volume whose use can not be read what the subscription allows, and says so', function () {
    [$app_instance, $server] = unmeasuredApp();
    $ceiling = (new AppStorageService($app_instance))->calculateTotalAppStorage();

    (new CheckVolumeUsage)->server($server);

    expect($ceiling)->toBeGreaterThanOrEqual(40);
    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && str_contains($request->url(), '/persistentvolumeclaims/nc-data') && $request['spec']['resources']['requests']['storage'] === "{$ceiling}Gi");
    $app_instance = $app_instance->fresh();
    expect($app_instance->setting('volumes.data.size'))->toBe($ceiling)
        ->and($app_instance->setting('volumes.data.claim_problem'))->toBe(__('admin.volumes.usage_unmeasured'));
});

it('does that once, and not for a volume that was read or that only started', function () {
    [$app_instance, $server] = unmeasuredApp();
    (new CheckVolumeUsage)->server($server);
    (new CheckVolumeUsage)->server($server);
    expect(Http::recorded(fn (Request $request) => $request->method() === 'PATCH'))->toHaveCount(1);

    [$started, $server] = unmeasuredApp(['made_at' => now()->subMinutes(10)->toIso8601String()]);
    (new CheckVolumeUsage)->server($server);
    expect($started->fresh()->setting('volumes.data.size'))->toBe(10);

    [$read, $server] = unmeasuredApp(['measured_at' => now()->toIso8601String(), 'used_gi' => 1.0]);
    (new CheckVolumeUsage)->server($server);
    expect($read->fresh()->setting('volumes.data.size'))->toBe(10);
});

it('does not make a volume smaller than it was grown to', function () {
    [$app_instance, $server] = unmeasuredApp(['size' => 100]);

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.size'))->toBe(100);
});
