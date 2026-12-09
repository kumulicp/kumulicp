<?php

use App\AppInstance;
use App\Console\Calls\CheckVolumeUsage;
use App\Updates\Aspects\ReleaseAspect;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\NodeStats;

/**
 * Notes how full each app's volumes are, and changes nothing else (docs/volume-sizing-plan.md, phase 1).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

it('keeps how full a volume is, and when that was read', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(12.5), 'capacityBytes' => NodeStats::gi(30)]]);

    expect((new CheckVolumeUsage)->server($server))->toBe(1);

    $app_instance = $app_instance->fresh();
    expect($app_instance->setting('volumes.data.used_gi'))->toBe(12.5)
        ->and($app_instance->setting('volumes.data.measured_at'))->not->toBeNull()
        ->and($app_instance->setting('volumes.data.enabled'))->toBeTrue();
});

it('measures the claim it was given by name, and each volume by its own claim', function () {
    [$app_instance, $server] = NodeStats::app(
        ['nc-mariadb-0', 'nc-data'],
        [
            ['claim' => 'restored', 'usedBytes' => NodeStats::gi(7), 'capacityBytes' => NodeStats::gi(30)],
            ['claim' => 'nc-mariadb-0', 'usedBytes' => NodeStats::gi(1), 'capacityBytes' => NodeStats::gi(8)],
        ],
        ['data' => ['enabled' => true, 'claim' => 'restored'], 'mariadb' => ['enabled' => true]],
    );

    expect((new CheckVolumeUsage)->server($server))->toBe(2);

    $app_instance = $app_instance->fresh();
    expect($app_instance->setting('volumes.data.used_gi'))->toBe(7.0)
        ->and($app_instance->setting('volumes.mariadb.used_gi'))->toBe(1.0);
});

it('leaves a volume it can not find as it was', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [], ['data' => ['enabled' => true, 'used_gi' => 5.0, 'measured_at' => '2026-12-01T00:00:00+00:00']]);

    expect((new CheckVolumeUsage)->server($server))->toBe(0);

    expect($app_instance->fresh()->setting('volumes.data.used_gi'))->toBe(5.0)
        ->and($app_instance->fresh()->setting('volumes.data.measured_at'))->toBe('2026-12-01T00:00:00+00:00');
});

it('does not guess a claim when the release has more than one that fits', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data', 'nc-other'], [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(2), 'capacityBytes' => NodeStats::gi(30)]]);

    expect((new CheckVolumeUsage)->server($server))->toBe(0)
        ->and($app_instance->fresh()->setting('volumes.data.used_gi'))->toBeNull();
});

it('is not a change to the app: its release is as up to date as it was', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(12), 'capacityBytes' => NodeStats::gi(30)]]);
    $before = (new ReleaseAspect)->fingerprint($app_instance);

    (new CheckVolumeUsage)->server($server);

    expect((new ReleaseAspect)->fingerprint($app_instance->fresh()))->toBe($before);
});

it('goes on when a server does not answer', function () {
    [$app_instance] = NodeStats::app(['nc-data'], []);
    Http::fake(fn () => Http::response(['message' => 'forbidden'], 403));

    (new CheckVolumeUsage)();

    expect($app_instance->fresh()->setting('volumes.data.used_gi'))->toBeNull();
});

it('leaves out an app that is not active', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(2), 'capacityBytes' => NodeStats::gi(30)]]);
    $app_instance->forceFill(['status' => 'deactivated'])->save();

    expect((new CheckVolumeUsage)->server($server))->toBe(0);
});

it('shows the admin what was read', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(4), 'capacityBytes' => NodeStats::gi(30)]]);
    (new CheckVolumeUsage)->server($server);

    $app_instance = AppInstance::find($app_instance->id);
    $fields = \App\Support\Volumes\VolumesForm::fields($app_instance, \App\Support\Volumes\Volumes::for($app_instance));

    expect(collect($fields)->firstWhere('name', 'data'))->toMatchArray(['used_gi' => 4.0]);
});

it('says why a volume could not be read, and stops when it is', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(2), 'capacityBytes' => NodeStats::gi(30)]]);
    $app_instance->forceFill(['settings' => [...$app_instance->settings, 'volumes' => ['data' => ['enabled' => true, 'usage_problem' => 'old']]]])->save();

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.usage_problem'))->toBeNull();
});

it('says so when the claim of a volume could not be told', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data', 'nc-other-data'], []);

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.usage_problem'))->toBe(__('admin.volumes.usage_claim_unknown'));
});

it('says so when the cluster does not report a volume', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], []);

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.usage_problem'))->toBe(__('admin.volumes.usage_not_reported'));
});

it('says so when a node does not let its volumes be read', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [], stats_status: 403);

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.usage_problem'))->toBe(__('admin.volumes.usage_unreadable'));
});

it('says so on every volume when the nodes can not be listed', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], []);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response(['message' => 'forbidden'], 403));

    expect(fn () => (new CheckVolumeUsage)->server($server))->toThrow(RuntimeException::class);
    expect($app_instance->fresh()->setting('volumes.data.usage_problem'))->toBe(__('admin.volumes.usage_unreadable'));
});

it('shows the admin why a volume could not be read', function () {
    [$app_instance, $server] = NodeStats::app(['nc-data'], [], stats_status: 403);
    (new CheckVolumeUsage)->server($server);

    $app_instance = AppInstance::find($app_instance->id);
    $fields = \App\Support\Volumes\VolumesForm::fields($app_instance, \App\Support\Volumes\Volumes::for($app_instance));

    expect(collect($fields)->firstWhere('name', 'data'))->toMatchArray(['usage_problem' => __('admin.volumes.usage_unreadable')]);
});
