<?php

use App\AppInstance;
use App\Events\Users\UserDeleted;
use App\Jobs\Updates\ScanInstancesForDrift;
use App\Listeners\ScanVolumeSizes;
use App\Services\AppInstance\AppStorageService;
use App\Support\Facades\Subscription;
use App\Support\Volumes\Volumes;
use App\Support\Volumes\VolumesForm;
use App\Updates\Aspects\ReleaseAspect;
use App\Updates\UpdateDrift;
use App\Updates\VolumeSizes;
use App\UpdateState;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * A volume that follows the quota falls behind it when the subscription grows (new users with access to the app,
 * a bigger plan): the release is then out of date, and the page says what the next one makes the volume.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// An app whose volume was last released at $given Gi, when the quota stored was $stored
function releasedAt(int $given, int $stored, array $volume = []): AppInstance
{
    $app_instance = Fixtures::instance('nextcloud', settings: [
        'storage_quota' => $stored,
        'volumes' => ['data' => ['enabled' => true, 'size' => $given, ...$volume]],
    ]);
    $app_instance->forceFill(['status' => 'active'])->save();

    $fingerprint = (new ReleaseAspect)->fingerprint($app_instance->fresh());
    UpdateState::create(['app_instance_id' => $app_instance->id, 'aspect' => 'release', 'fingerprint' => $fingerprint, 'current_fingerprint' => $fingerprint, 'applied_at' => now()]);

    return $app_instance->fresh();
}

function allowed(AppInstance $app_instance): int
{
    return (new AppStorageService($app_instance->fresh()))->calculateTotalAppStorage();
}

it('keeps the stored quota what the subscription gives', function () {
    $app_instance = releasedAt(1, 1);
    expect(allowed($app_instance))->toBeGreaterThan(1);

    expect((new AppStorageService($app_instance))->refreshQuota())->toBeTrue()
        ->and($app_instance->fresh()->setting('storage_quota'))->toBe(allowed($app_instance))
        ->and((new AppStorageService($app_instance->fresh()))->refreshQuota())->toBeFalse();
});

it('says the release is out of date when the quota grew past what the volume was last given', function () {
    $app_instance = releasedAt(1, 1);

    expect(app(VolumeSizes::class)->check($app_instance))->toBe(['data' => allowed($app_instance)])
        ->and(app(UpdateDrift::class)->drift($app_instance->fresh()))->toBe(['release'])
        ->and(UpdateState::where('app_instance_id', $app_instance->id)->first()->drift_detected_at)->not->toBeNull();
});

it('says nothing when the volume has what the subscription gives', function () {
    $app_instance = releasedAt(30, 1);
    $app_instance->forceFill(['settings' => [...$app_instance->settings, 'volumes' => ['data' => ['enabled' => true, 'size' => allowed($app_instance)]]]])->save();

    expect(app(VolumeSizes::class)->check($app_instance->fresh()))->toBe([])
        ->and(app(UpdateDrift::class)->drift($app_instance->fresh()))->toBe([]);
});

it('leaves a volume that is sized by what it holds: it is grown as it fills', function () {
    $app_instance = releasedAt(1, 1, ['sizing' => 'usage']);

    expect(app(VolumeSizes::class)->check($app_instance))->toBe([])
        ->and(app(UpdateDrift::class)->drift($app_instance->fresh()))->toBe([]);
});

it('says nothing of a volume that was never released with a size', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['storage_quota' => 1, 'volumes' => ['data' => ['enabled' => true]]]);

    expect(Volumes::for($app_instance->fresh())->behind())->toBe([]);
});

it('is looked for when the apps are scanned for what is out of date', function () {
    $app_instance = releasedAt(1, 1);

    ScanInstancesForDrift::dispatchSync([$app_instance->id]);

    expect(UpdateState::where('app_instance_id', $app_instance->id)->first()->drift_detected_at)->not->toBeNull();
});

it('is looked for in a job, which has no organization of its own until the scan sets one', function () {
    $app_instance = releasedAt(1, 1);
    $expected = allowed($app_instance);

    // What a queued job starts with: nothing resolved, no current organization, and the subscription used before
    // the scan sets the organization of the app it goes through
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();
    Subscription::get();

    expect(app(VolumeSizes::class)->check(AppInstance::find($app_instance->id)))->toBe(['data' => $expected]);
});

it('is looked for when the users of an organization change', function () {
    Queue::fake();
    $app_instance = releasedAt(1, 1);

    (new ScanVolumeSizes)->handle(new UserDeleted($app_instance->organization));

    Queue::assertPushed(ScanInstancesForDrift::class, fn ($job) => in_array($app_instance->id, $job->instance_ids));
});

it('shows the admin what the next release makes the volume', function () {
    $app_instance = releasedAt(1, 1);
    app(VolumeSizes::class)->check($app_instance);

    $app_instance = AppInstance::find($app_instance->id);
    $field = collect(VolumesForm::fields($app_instance, Volumes::for($app_instance)))->firstWhere('name', 'data');

    expect($field['pending_size'])->toBe(allowed($app_instance));
});
