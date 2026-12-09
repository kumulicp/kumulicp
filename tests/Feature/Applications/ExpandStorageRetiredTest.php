<?php

use App\Updates\UpdateDrift;
use App\UpdateState;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * A volume is grown while its app runs, and never by stopping the app (docs/volume-sizing-plan.md, phase 4).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

it('does not stop an app for a flag that used to expand its volume', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['expand_storage' => true]);

    // Whatever the app runs with, and not the 0 the flag used to give
    expect(Fixtures::chart($app_instance->fresh())->replicaCount())->not->toBe(0);
});

it('still stops an app that is moving to another server', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['quiesced_for_move' => true]);

    expect(Fixtures::chart($app_instance->fresh())->replicaCount())->toBe(0);
});

it('removes the flag from every app, and has the ones it had stopped released again', function () {
    $stopped = Fixtures::instance('nextcloud', settings: ['expand_storage' => true, 'other' => 'kept']);
    $done = Fixtures::instance('nextcloud', settings: ['expand_storage' => false]);
    $never = Fixtures::instance('nextcloud');

    foreach ([$stopped, $done] as $app_instance) {
        UpdateState::create(['app_instance_id' => $app_instance->id, 'aspect' => 'release', 'fingerprint' => 'a', 'current_fingerprint' => 'a', 'applied_at' => now()]);
    }

    (require database_path('migrations/2026_12_08_000000_remove_expand_storage.php'))->up();

    expect($stopped->fresh()->setting('expand_storage'))->toBeNull()
        ->and($stopped->fresh()->setting('other'))->toBe('kept')
        ->and($done->fresh()->setting('expand_storage'))->toBeNull()
        ->and($never->fresh()->setting('expand_storage'))->toBeNull()
        ->and(UpdateState::where('app_instance_id', $stopped->id)->value('fingerprint'))->toBe(UpdateDrift::INVALIDATED)
        ->and(UpdateState::where('app_instance_id', $done->id)->value('fingerprint'))->toBe('a');
});
