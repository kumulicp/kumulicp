<?php

use App\Updates\Aspects\ReleaseAspect;
use App\UpdateState;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * The volumes are part of what a release is deployed as (docs/volumes-and-settings-plan.md): a changed claim
 * or class shows the app as out of date, and the migration does not.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
    $this->aspect = new ReleaseAspect;
});

it('is the fingerprint from before for an app that has no volumes set', function () {
    $app_instance = Fixtures::instance('nextcloud');

    expect($this->aspect->fingerprint($app_instance))->toBe($this->aspect->fingerprint($app_instance, true, false));
});

it('changes with a claim, a class or an access mode of the instance, or the plan\'s', function (array $change) {
    $app_instance = Fixtures::instance('nextcloud');
    $before = $this->aspect->fingerprint($app_instance);

    foreach ($change as $path => $value) {
        str_starts_with($path, 'plan.')
            ? $app_instance->plan->forceFill(['settings' => [...$app_instance->plan->settings, 'volumes' => ['data' => [substr($path, 5) => $value]]]])->save()
            : $app_instance->updateSetting($path, $value);
    }

    expect($this->aspect->fingerprint($app_instance->fresh()))->not->toBe($before);
})->with([
    'a claim' => [['volumes.data.claim' => 'restored-data']],
    'a class' => [['volumes.data.storage_class' => 'fast']],
    'a mode' => [['volumes.data.access_mode' => 'ReadWriteMany']],
    'the plan\'s class' => [['plan.storage_class' => 'fast']],
]);

it('does not change when the size of a volume that follows the quota is written back', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['claim' => 'restored-data']]]);
    $before = $this->aspect->fingerprint($app_instance);

    $app_instance->updateSetting('volumes.data.size', 40);

    expect($this->aspect->fingerprint($app_instance->fresh()))->toBe($before);
});

it('stamps the releases that were current with the volumes the migration wrote, and leaves the stale ones', function () {
    $current = Fixtures::instance('nextcloud', ['persistence-enabled' => true]);
    $stale = Fixtures::instance('nextcloud', ['persistence-enabled' => true]);

    foreach ([$current, $stale] as $app_instance) {
        $app_instance->updateSetting('configurations.persistence-storageClass', 'fast');
        UpdateState::create([
            'app_instance_id' => $app_instance->id,
            'aspect' => 'release',
            'fingerprint' => $app_instance === $stale ? 'older' : $this->aspect->fingerprint($app_instance->fresh(), true, false),
            'current_fingerprint' => $app_instance === $stale ? 'older' : $this->aspect->fingerprint($app_instance->fresh(), true, false),
            'applied_at' => now(),
        ]);
    }

    $this->artisan('volumes:migrate')->assertSuccessful();

    $now = $this->aspect->fingerprint($current->fresh());

    expect($now)->not->toBe($this->aspect->fingerprint($current->fresh(), true, false))
        ->and(UpdateState::where('app_instance_id', $current->id)->first()->fingerprint)->toBe($now)
        ->and(UpdateState::where('app_instance_id', $current->id)->first()->current_fingerprint)->toBe($now)
        ->and(UpdateState::where('app_instance_id', $stale->id)->first()->fingerprint)->toBe('older');
});

it('does not stamp anything for a dry run', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-enabled' => true]);
    $app_instance->updateSetting('configurations.persistence-storageClass', 'fast');
    $old = $this->aspect->fingerprint($app_instance->fresh(), true, false);
    UpdateState::create(['app_instance_id' => $app_instance->id, 'aspect' => 'release', 'fingerprint' => $old, 'current_fingerprint' => $old, 'applied_at' => now()]);

    $this->artisan('volumes:migrate', ['--dry-run' => true])->assertSuccessful();

    expect(UpdateState::where('app_instance_id', $app_instance->id)->first()->fingerprint)->toBe($old);
});

it('is the same for a field that is null as for one that is not there', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['storage_class' => 'fast']]]);
    $before = $this->aspect->fingerprint($app_instance);

    // A move to a new volume clears the claim
    $app_instance->updateSetting('volumes.data.claim', null);
    $app_instance->updateSetting('volumes.data.made_at', '2026-11-01T00:00:00+00:00');

    expect($this->aspect->fingerprint($app_instance->fresh()))->toBe($before);
});
