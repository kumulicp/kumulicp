<?php

use App\AppInstance;
use App\Services\AppInstance\AppStorageService;
use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * A shared app's children (and addons) keep their data in their parent's volume: the parent's quota counts what
 * they are given, and they have no quota of their own.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// A child on a shared plan, which lives in the hub's volume
function childOf(AppInstance $hub, array $settings = []): AppInstance
{
    $child = Fixtures::instance('nextcloud', settings: $settings);
    $child->forceFill(['parent_id' => $hub->id])->save();
    $child->plan->forceFill(['settings' => [...$child->plan->settings, 'server_type' => 'shared']])->save();

    return $child->fresh();
}

function quotaOf(AppInstance $app_instance): int
{
    return (new AppStorageService($app_instance->fresh()))->calculateTotalAppStorage();
}

it('counts what each child is given in the hub\'s quota', function () {
    $hub = Fixtures::instance('nextcloud');
    $alone = quotaOf($hub);

    $child = childOf($hub);
    $own = (new AppStorageService($child))->ownStorage();

    expect($own)->toBeGreaterThan(0)
        ->and(quotaOf($hub))->toBe($alone + $own);

    childOf($hub);

    expect(quotaOf($hub))->toBe($alone + 2 * $own);
});

it('counts the children\'s children too, once', function () {
    $hub = Fixtures::instance('nextcloud');
    $alone = quotaOf($hub);
    $child = childOf($hub);
    $grandchild = childOf($child);
    $own = (new AppStorageService($grandchild))->ownStorage();

    expect(quotaOf($hub))->toBe($alone + 2 * $own);
});

it('does not count one that is deactivated, or that only has the hub as its domain\'s parent', function () {
    $hub = Fixtures::instance('nextcloud');
    $alone = quotaOf($hub);

    $deactivated = childOf($hub);
    $deactivated->forceFill(['status' => 'deactivated'])->save();

    // Not shared, and not an addon: it has its own volume
    $own_volume = Fixtures::instance('nextcloud');
    $own_volume->forceFill(['parent_id' => $hub->id])->save();

    expect(quotaOf($hub))->toBe($alone);
});

it('puts the children in the volume the hub is sized by', function () {
    $hub = Fixtures::instance('nextcloud');
    $child = childOf($hub);
    $own = (new AppStorageService($child))->ownStorage();

    // The quota is worked out when there is none stored
    expect((new AppStorageService($hub->fresh()))->totalAppStorage())->toBe(quotaOf($hub))
        ->and(quotaOf($hub))->toBeGreaterThanOrEqual($own);
});

it('gives a child no quota of its own, and stores none', function () {
    $hub = Fixtures::instance('nextcloud');
    // One that kept a quota from before is not sized by it either
    $child = childOf($hub, ['storage_quota' => 4]);
    $service = new AppStorageService($child);

    expect($service->totalAppStorage())->toBe(0)
        ->and($service->updateQuota())->toBe(0)
        ->and($child->fresh()->setting('storage_quota'))->toBe(4);
});

it('removes what a child kept of a quota, and leaves the hub\'s', function () {
    $hub = Fixtures::instance('nextcloud', settings: ['storage_quota' => 9, 'expand_storage' => false]);
    $child = childOf($hub, ['storage_quota' => 4, 'expand_storage' => true, 'chart_storage' => 4, 'other' => 'kept']);
    $domain_child = Fixtures::instance('nextcloud', settings: ['storage_quota' => 6]);
    $domain_child->forceFill(['parent_id' => $hub->id])->save();

    (require database_path('migrations/2026_12_01_000000_remove_children_storage_quota.php'))->up();

    expect($child->fresh()->setting('storage_quota'))->toBeNull()
        ->and($child->fresh()->setting('expand_storage'))->toBeNull()
        ->and($child->fresh()->setting('chart_storage'))->toBeNull()
        ->and($child->fresh()->setting('other'))->toBe('kept')
        ->and($hub->fresh()->setting('storage_quota'))->toBe(9)
        // It has a volume of its own
        ->and($domain_child->fresh()->setting('storage_quota'))->toBe(6);
});
