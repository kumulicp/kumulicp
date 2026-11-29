<?php

use App\Support\Volumes\VolumeHandover;
use App\Support\Volumes\Volumes;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * The generic app's volumes are a list its plan defines (`persistence-<index>-name` and `mountPath`). Each item
 * is the volume of its name, at `volumes.<name>` like every app's, and the migration moves what an item kept.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// A second item, as the plan's configurations page adds one
function secondItem(): array
{
    return collect(['name', 'mountPath'])->mapWithKeys(fn ($field) => ["persistence-1-{$field}" => ['name' => "persistence-1-{$field}", 'type' => 'string', 'persistent' => false, 'additional' => true, 'default' => null]])->all();
}

it('has a volume for each item of the list, by its name', function () {
    $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true, 'persistence-1-name' => 'uploads', 'persistence-1-mountPath' => '/uploads'], additional_configs: secondItem());

    $volumes = Volumes::for($app_instance);

    expect(array_keys($volumes->all()))->toBe(['data', 'uploads'])
        ->and($volumes->get('uploads')->takesClaim())->toBeTrue()
        ->and($volumes->get('uploads')->followsQuota())->toBeTrue();
});

it('does not follow the quota for an item the plan gives a size', function () {
    $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true]);
    $plan = $app_instance->plan;
    $plan->settings = [...$plan->settings, 'volumes' => ['data' => ['size' => 5]]];
    $plan->save();

    $volume = Volumes::for($app_instance->fresh())->get('data');

    expect($volume->followsQuota())->toBeFalse()->and($volume->size())->toBe(5);
});

it('moves what each item kept into the volume of its name', function () {
    $app_instance = Fixtures::instance(
        'generic',
        ['persistence-enabled' => true, 'persistence-1-name' => 'uploads', 'persistence-1-mountPath' => '/uploads', 'persistence-0-accessMode' => 'ReadWriteMany', 'persistence-0-storageClass' => 'fast'],
        ['chart_storage' => 7, 'configurations' => ['persistence-0-existingClaim' => 'restored-data']],
        secondItem(),
    );

    Artisan::call('volumes:migrate');
    $volumes = Volumes::for($app_instance->fresh());

    expect($volumes->get('data')->claim())->toBe('restored-data')
        ->and($volumes->get('data')->accessMode())->toBe('ReadWriteMany')
        ->and($volumes->get('data')->storageClass())->toBe('fast')
        // What the app was given is where a volume that follows the quota starts: it can't be made smaller
        ->and($volumes->get('data')->size())->toBe(7)
        ->and($volumes->get('uploads')->claim())->toBeNull();
});

it('keeps an instance\'s own size, and does not keep a claim a plan holds', function () {
    $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true, 'persistence-0-existingClaim' => 'plan-claim'], ['configurations' => ['persistence-0-size' => 20]]);

    Artisan::call('volumes:migrate');
    $volume = Volumes::for($app_instance->fresh())->get('data');

    expect($volume->size())->toBe(20)->and($volume->claim())->toBeNull();
});

it('takes a claim from the move only when there is one volume for it', function () {
    $one = Fixtures::instance('generic', ['persistence-enabled' => true]);
    $two = Fixtures::instance('generic', ['persistence-enabled' => true, 'persistence-1-name' => 'uploads', 'persistence-1-mountPath' => '/uploads'], additional_configs: secondItem());

    expect(VolumeHandover::supports($one))->toBeTrue()
        ->and(VolumeHandover::supports($two))->toBeFalse();
});
