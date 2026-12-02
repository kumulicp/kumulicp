<?php

use App\Support\Volumes\VolumeSettingsMigrator;
use App\User;
use Tests\Support\TestSupports;

/**
 * The places a chart used to keep its volume in, which the cleanup migration deletes (docs/volumes-and-settings-plan.md).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();
    $this->actingAs(User::find(1));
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
