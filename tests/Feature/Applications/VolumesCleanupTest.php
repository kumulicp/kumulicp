<?php

use App\Updates\Aspects\ReleaseAspect;
use App\UpdateState;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * The cleanup: the places each chart used to keep its volumes in are deleted, and the apps render as they did
 * (docs/volumes-and-settings-plan.md).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function runCleanup(): void
{
    (require database_path('migrations/2026_11_30_000000_remove_old_volume_settings.php'))->up();
}

it('deletes the old places, after copying them, and the app renders as it did', function () {
    $app_instance = Fixtures::instance(
        'nextcloud',
        ['persistence-storageClass' => 'fast', 'persistence-enabled' => true, 'redis' => ['master' => ['persistence' => ['enabled' => true, 'size' => '3Gi', 'annotations' => ['kept' => 'yes']]]]],
        ['existing_claim' => 'restored-data', 'chart_storage' => 40, 'override' => ['pvc' => ['name' => 'found'], 'other' => 'kept']],
    );
    $before = Fixtures::values(Fixtures::migrated($app_instance));

    runCleanup();

    $settings = $app_instance->fresh()->settings;
    $plan = $app_instance->plan->fresh()->settings;

    expect($settings)->not->toHaveKeys(['existing_claim', 'chart_storage', 'override.pvc'])
        ->and($settings['override']['other'])->toBe('kept')
        ->and($plan['configurations'])->not->toHaveKeys(['persistence-storageClass', 'persistence-enabled'])
        // What the subchart takes that is not a volume's is left
        ->and($plan['configurations']['redis']['master']['persistence'])->toBe(['annotations' => ['kept' => 'yes']])
        ->and($settings['volumes']['data'])->toMatchArray(['claim' => 'restored-data', 'size' => 40])
        ->and(Fixtures::values($app_instance->fresh()))->toBe($before);
});

it('copies what was not copied yet before it deletes it', function () {
    $app_instance = Fixtures::instance('wordpress', settings: ['override' => ['pvc' => ['name' => 'restored-data']]]);

    runCleanup();

    expect($app_instance->fresh()->setting('volumes.data.claim'))->toBe('restored-data')
        ->and($app_instance->fresh()->setting('override.pvc'))->toBeNull();
});

it('deletes the generic items\' old configurations, from the plan\'s added ones too', function () {
    $added = collect(['name', 'mountPath', 'size'])->mapWithKeys(fn ($field) => ["persistence-1-{$field}" => ['name' => "persistence-1-{$field}", 'type' => 'string', 'persistent' => false, 'additional' => true, 'default' => null]])->all();
    $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true, 'persistence-1-name' => 'uploads', 'persistence-1-mountPath' => '/uploads', 'persistence-1-size' => 5], additional_configs: $added);

    runCleanup();

    $plan = $app_instance->plan->fresh()->settings;

    expect($plan['configurations'])->toHaveKeys(['persistence-enabled', 'persistence-1-name'])
        ->not->toHaveKey('persistence-1-size')
        ->and($plan['additionalConfigs'])->toHaveKeys(['persistence-1-name', 'persistence-1-mountPath'])
        ->not->toHaveKey('persistence-1-size')
        ->and($plan['volumes']['uploads']['size'])->toBe(5);
});

it('keeps a release that was up to date up to date, and leaves one that was not', function () {
    $current = Fixtures::migrated(Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast']));
    $stale = Fixtures::migrated(Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast']));
    $aspect = new ReleaseAspect;

    foreach ([$current, $stale] as $app_instance) {
        $fingerprint = $app_instance === $stale ? 'older' : $aspect->fingerprint($app_instance);
        UpdateState::create(['app_instance_id' => $app_instance->id, 'aspect' => 'release', 'fingerprint' => $fingerprint, 'current_fingerprint' => $fingerprint, 'applied_at' => now()]);
    }

    runCleanup();

    expect(UpdateState::where('app_instance_id', $current->id)->first()->fingerprint)->toBe($aspect->fingerprint($current->fresh()))
        ->and(UpdateState::where('app_instance_id', $stale->id)->first()->fingerprint)->toBe('older');
});

it('keeps a configuration the app\'s profile still has, though a chart once kept a volume in one of that name', function () {
    // The generic app's switch for its list
    $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true]);
    $before = Fixtures::values($app_instance);

    runCleanup();

    expect($app_instance->plan->fresh()->setting('configurations.persistence-enabled'))->toBeTrue()
        ->and(Fixtures::values($app_instance->fresh())['persistence'])->toBe($before['persistence']);
});
