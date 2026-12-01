<?php

use App\Support\Volumes\Volumes;
use App\Updates\Aspects\ReleaseAspect;
use App\UpdateState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * The volume settings are copied by the migrations, as the code is deployed, so no release renders before they are
 * where the charts read them (docs/volumes-and-settings-plan.md, R1).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
    Storage::fake(config('filesystems.app_backup'));
});

// The archive taken on the release before
function takeArchive(): void
{
    Artisan::call('backup:charts');
}

function runCopyMigration(): void
{
    (require database_path('migrations/2026_11_29_000000_copy_volume_settings.php'))->up();
}

it('copies the old settings to where the charts read them', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast'], ['existing_claim' => 'restored-data']);
    takeArchive();

    runCopyMigration();

    $volume = Volumes::for($app_instance->fresh())->get('data');

    expect($volume->claim())->toBe('restored-data')->and($volume->storageClass())->toBe('fast');
});

it('keeps an app that was up to date up to date', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast'], ['existing_claim' => 'restored-data']);
    takeArchive();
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
    takeArchive();

    $this->artisan('volumes:migrate');
    $once = $app_instance->fresh()->settings;

    runCopyMigration();

    expect($app_instance->fresh()->settings)->toBe($once);
});

it('stops, changing nothing, when there are apps and no archive of what they were given', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast'], ['existing_claim' => 'restored-data']);
    $before = $app_instance->fresh()->settings;

    expect(fn () => runCopyMigration())->toThrow(RuntimeException::class, 'backup:charts');

    expect($app_instance->fresh()->settings)->toBe($before);
});

it('goes without an archive when told to, and when there are no apps', function () {
    runCopyMigration();

    config(['filesystems.volumes_skip_archive_check' => true]);
    $app_instance = Fixtures::instance('nextcloud', settings: ['existing_claim' => 'restored-data']);

    runCopyMigration();

    expect($app_instance->fresh()->setting('volumes.data.claim'))->toBe('restored-data');
});

it('says in the log whether the apps render as they did in the archive', function () {
    Log::spy();
    $app_instance = Fixtures::instance('nextcloud');
    takeArchive();

    runCopyMigration();

    Log::shouldHaveReceived('log')->withArgs(fn ($level, $message) => $level === 'info' && str_contains($message, 'render as they did'))->once();

    // Something the copy did not carry over: a claim the old settings had and nothing moved
    $app_instance->updateSetting('volumes.data.storage_class', 'fast');
    runCopyMigration();

    Log::shouldHaveReceived('log')->withArgs(fn ($level, $message) => $level === 'warning' && str_contains($message, 'found differences'))->once();
});
