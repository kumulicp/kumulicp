<?php

use App\Support\Facades\Application;
use App\Support\Volumes\VolumeSettingsMigrator;
use App\User;
use Tests\Support\Applications\VolumeFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * The places a chart used to keep its volume in are not on the plan's configurations page, and a save of it keeps
 * them until the cleanup release, so the code from before can be rolled back to (docs/volumes-and-settings-plan.md, R2).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();
    $this->actingAs(User::find(1));
});

it('keeps the old volume configurations when the plan\'s configurations are saved', function () {
    $app_instance = Fixtures::instance('nextcloud', ['persistence-storageClass' => 'fast', 'persistence-accessMode' => 'ReadWriteMany', 'persistence-enabled' => true]);
    $plan = $app_instance->plan;

    // What the page sends: every configuration it shows, as it is
    $sent = collect(Application::profileFor($plan)->configurations())
        ->map(fn ($config) => ($config['type'] ?? null) === 'json' ? json_encode($config['default'] ?? null) : ($config['default'] ?? null))
        ->all();

    $this->put("/admin/apps/{$app_instance->application->slug}/plans/{$plan->id}/configurations", ['configurations' => $sent])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($plan->fresh()->setting('configurations'))->toMatchArray([
        'persistence-storageClass' => 'fast',
        'persistence-accessMode' => 'ReadWriteMany',
        'persistence-enabled' => true,
    ]);
});

it('is only the places a chart kept a volume in', function () {
    expect(VolumeSettingsMigrator::legacyConfigurations([
        'persistence-storageClass' => 'fast',
        'persistence-accessModes' => ['ReadWriteOnce'],
        'persistence-1-existingClaim' => 'c',
        'persistence-0-size' => 5,
        'persistence-0-name' => 'data',
        'php-memory-limit' => '1G',
    ]))->toBe([
        'persistence-storageClass' => 'fast',
        'persistence-accessModes' => ['ReadWriteOnce'],
        'persistence-1-existingClaim' => 'c',
        'persistence-0-size' => 5,
    ]);
});
