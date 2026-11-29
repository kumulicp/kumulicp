<?php

use App\Support\Volumes\Volumes;
use App\Updates\Aspects\ReleaseAspect;
use App\UpdateState;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * The volume settings are copied by the migrations, as the code is deployed, so no release renders before they are
 * where the charts read them (docs/volumes-and-settings-plan.md, R1).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function runCopyMigration(): void
{
    (require database_path('migrations/2026_11_29_000000_copy_volume_settings.php'))->up();
}

it('copies the old settings to where the charts read them', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast'], ['existing_claim' => 'restored-data']);

    runCopyMigration();

    $volume = Volumes::for($app_instance->fresh())->get('data');

    expect($volume->claim())->toBe('restored-data')->and($volume->storageClass())->toBe('fast');
});

it('keeps an app that was up to date up to date', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast'], ['existing_claim' => 'restored-data']);
    $aspect = new ReleaseAspect;
    $old = $aspect->fingerprint($app_instance, true, false);
    UpdateState::create(['app_instance_id' => $app_instance->id, 'aspect' => 'release', 'fingerprint' => $old, 'current_fingerprint' => $old, 'applied_at' => now()]);

    runCopyMigration();

    $now = $aspect->fingerprint($app_instance->fresh());

    // The volumes are in it now, and the release is stamped with it
    expect($now)->not->toBe($old)
        ->and(UpdateState::where('app_instance_id', $app_instance->id)->first()->fingerprint)->toBe($now);
});

it('changes nothing when it is run again, or after the command was run by hand', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast'], ['existing_claim' => 'restored-data']);

    $this->artisan('volumes:migrate');
    $once = $app_instance->fresh()->settings;

    runCopyMigration();

    expect($app_instance->fresh()->settings)->toBe($once);
});
