<?php

use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Organization;
use App\Support\Volumes\Volumes;
use App\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\VolumeFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * The admin's form for an instance's volumes (docs/volumes-and-settings-plan.md, the forms). A volume's settings
 * are given when it is enabled, and are fixed once it is in use, as Kubernetes fixes them. The only change that
 * is left is the claim of the volume that holds the files.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();
    $this->actingAs(User::find(1));
});

// The app's web server is a cluster that can be asked (the factory's is not one)
function onCluster($app_instance)
{
    $app_instance->web_server->server->forceFill([
        'interface' => 'kubernetes',
        'address' => 'https://k8s.example.test/',
        'api_key' => 'token',
        'api_secret' => 'secret',
        'settings' => ['k8s_auth_type' => 'bearer_token'],
    ])->save();

    return $app_instance->fresh();
}

function volumeUrl($app_instance, string $volume, string $suffix = ''): string
{
    return "/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/volumes/{$volume}{$suffix}";
}

it('shows what is known of each volume, which can be set and which can not', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true, 'storage_class' => 'fast', 'claim' => 'restored-data']]]);
    $app_instance->forceFill(['status' => 'active'])->save();

    $this->get("/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit")
        ->assertInertia(fn ($page) => $page
            ->where('volumes.0.name', 'data')
            ->where('volumes.0.locked', true)
            ->where('volumes.0.can_change_claim', true)
            ->where('volumes.0.effective.storage_class', 'fast')
            ->where('volumes.0.effective.claim', 'restored-data')
            ->where('volumes.1.name', 'redis-master')
            ->where('volumes.1.locked', false)
            ->where('volumes.1.can_change_claim', false));
});

it('enables the data volume with its class, which can not be set after', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(volumeUrl($app_instance, 'data'), ['enabled' => true, 'storage_class' => 'fast'])->assertSessionHasNoErrors();
    $this->put(volumeUrl($app_instance, 'data'), ['enabled' => true, 'storage_class' => 'slow'])->assertSessionHas('error');

    expect(Volumes::for($app_instance->fresh())->get('data')->storageClass())->toBe('fast');
});

it('gives a volume its settings while it is enabled for the first time', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(volumeUrl($app_instance, 'redis-master'), ['enabled' => true, 'size' => 4, 'storage_class' => 'fast'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $volume = Volumes::for($app_instance->fresh())->get('redis-master');

    expect($volume->enabled())->toBeTrue()->and($volume->size())->toBe(4)->and($volume->storageClass())->toBe('fast');
});

it('does not change the settings of a volume that is in use', function (string $name, array $values) {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true], 'redis-master' => ['enabled' => true, 'size' => 4]]]);
    $before = $app_instance->fresh()->settings;

    $this->put(volumeUrl($app_instance, $name), $values)->assertSessionHas('error');

    expect($app_instance->fresh()->settings)->toBe($before);
})->with([
    'one enabled before' => ['redis-master', ['enabled' => true, 'size' => 9]],
    'the data volume, always in use' => ['data', ['storage_class' => 'fast']],
]);

it('refuses what a volume that is not in use can not have', function (array $values, string $key) {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(volumeUrl($app_instance, 'redis-master'), ['enabled' => true, ...$values])->assertSessionHasErrors($key);
})->with([
    'a class that is not a name' => [['storage_class' => 'Not A Name'], 'storage_class'],
    'an access mode that does not exist' => [['access_mode' => 'Sometimes'], 'access_mode'],
    'not enabling it' => [['enabled' => false], 'enabled'],
    'a size of nothing' => [['size' => 0], 'size'],
]);

it('is not found for a volume the app does not have, or another organization', function () {
    $app_instance = Fixtures::instance('nextcloud');
    $other = Organization::factory()->create();

    $this->put(volumeUrl($app_instance, 'nope'), ['enabled' => true])->assertNotFound();
    $this->put("/admin/organizations/{$other->id}/apps/{$app_instance->id}/volumes/redis-master", ['enabled' => true])->assertNotFound();
});

describe('changing the claim', function () {
    it('points the volume that holds the files at another existing claim', function () {
        // The cluster has it, and it is bound
        Http::fake(fn () => Http::response(['kind' => 'PersistentVolumeClaim', 'status' => ['phase' => 'Bound']]));
        $app_instance = onCluster(Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true, 'claim' => 'old-data']]]));
        $app_instance->forceFill(['status' => 'active'])->save();

        $this->put(volumeUrl($app_instance, 'data', '/claim'), ['claim' => 'restored-data'])->assertRedirect()->assertSessionHasNoErrors();

        expect(Volumes::for($app_instance->fresh())->get('data')->claim())->toBe('restored-data');
    });

    it('is refused while the app is being worked on', function () {
        $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);
        $app_instance->forceFill(['status' => 'updating'])->save();

        $this->put(volumeUrl($app_instance, 'data', '/claim'), ['claim' => 'restored-data'])->assertSessionHas('error');

        expect(Volumes::for($app_instance->fresh())->get('data')->claim())->toBeNull();
    });

    it('is refused for a volume that makes its own claim', function () {
        $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['redis-master' => ['enabled' => true]]]);
        $app_instance->forceFill(['status' => 'active'])->save();

        $this->put(volumeUrl($app_instance, 'redis-master', '/claim'), ['claim' => 'mine'])->assertSessionHas('error');
    });

    it('wants a name that is a claim name', function (?string $claim) {
        $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);
        $app_instance->forceFill(['status' => 'active'])->save();

        $this->put(volumeUrl($app_instance, 'data', '/claim'), ['claim' => $claim])->assertSessionHasErrors('claim');
    })->with([[null], ['Not A Name']]);
});

it('writes nothing when the page is opened', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]], 'storage_quota' => 30]);
    $before = $app_instance->fresh()->settings;

    $this->get("/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit")
        ->assertInertia(fn ($page) => $page->where('volumes.0.effective.size', 30));

    expect($app_instance->fresh()->settings)->toBe($before);
});

it('keeps a volume that a release made locked, though it is off again', function () {
    // Its claim can still be there, with the class it was made with
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['redis-master' => ['enabled' => false, 'made_at' => '2026-11-01T00:00:00+00:00']]]);

    $this->put(volumeUrl($app_instance, 'redis-master'), ['enabled' => true, 'storage_class' => 'fast'])->assertSessionHas('error');

    expect(Volumes::for($app_instance->fresh())->get('redis-master')->storageClass())->toBe('');
});

it('marks each volume a release is started with as made, once', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true, 'made_at' => 'earlier']]]);

    ClaimGrowth::made($app_instance);

    $volumes = $app_instance->fresh()->settings['volumes'];

    expect($volumes['data']['made_at'])->toBe('earlier')
        ->and($volumes)->not->toHaveKey('redis-master');
});

describe('the claim it is changed to', function () {
    it('has to be there', function () {
        Http::fake(fn () => Http::response(['kind' => 'Status', 'code' => 404], 404));
        $app_instance = onCluster(Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]));
        $app_instance->forceFill(['status' => 'active'])->save();

        $this->put(volumeUrl($app_instance, 'data', '/claim'), ['claim' => 'not-there'])->assertSessionHasErrors('claim');

        expect(Volumes::for($app_instance->fresh())->get('data')->claim())->toBeNull();
    });

    it('has to be bound', function () {
        Http::fake(fn () => Http::response(['kind' => 'PersistentVolumeClaim', 'status' => ['phase' => 'Pending']]));
        $app_instance = onCluster(Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]));
        $app_instance->forceFill(['status' => 'active'])->save();

        $this->put(volumeUrl($app_instance, 'data', '/claim'), ['claim' => 'restored-data'])->assertSessionHasErrors('claim');
    });
});

it('lets the admin choose how a volume that follows the quota is sized, while it is set up', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(volumeUrl($app_instance, 'data'), ['enabled' => true, 'sizing' => 'usage'])->assertSessionHasNoErrors();

    expect(Volumes::for($app_instance->fresh())->get('data')->sizing())->toBe('usage');
});

it('does not take a sizing that is not one, or for a volume that has a size of its own', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(volumeUrl($app_instance, 'data'), ['enabled' => true, 'sizing' => 'always'])->assertSessionHasErrors('sizing');
    $this->put(volumeUrl($app_instance, 'redis-master'), ['enabled' => true, 'sizing' => 'usage'])->assertSessionHasErrors('sizing');
});

it('shows the admin how a volume is sized, and what it is guaranteed and allowed', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true, 'sizing' => 'usage']]]);

    $this->get("/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit")
        ->assertInertia(fn ($page) => $page
            ->where('volumes.0.effective.sizing', 'usage')
            ->where('volumes.0.own.sizing', 'usage')
            ->has('volumes.0.guaranteed_gi')
            ->has('volumes.0.ceiling_gi')
            ->where('volumes.1.effective.sizing', null)
            ->where('volumes.1.guaranteed_gi', null));
});

describe('an app with no volumes of its own', function () {
    // The page shows none, and what would change one is not found
    function hasNoVolumes($test, $app_instance): void
    {
        $test->get("/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit")
            ->assertInertia(fn ($page) => $page->where('volumes', []));

        $test->put(volumeUrl($app_instance, 'redis-master'), ['enabled' => true])->assertNotFound();
        $test->put(volumeUrl($app_instance, 'data', '/claim'), ['claim' => 'restored-data'])->assertNotFound();
        $test->put(volumeUrl($app_instance, 'data', '/sizing'), ['sizing' => null])->assertNotFound();
    }

    it('is a shared app\'s child, which is deployed by the release of the app it lives in', function () {
        $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);
        $app_instance->forceFill(['parent_id' => Fixtures::instance('nextcloud')->id])->save();
        $app_instance->plan->forceFill(['settings' => [...$app_instance->plan->settings, 'server_type' => 'shared']])->save();

        expect($app_instance->fresh()->usesOwnResources())->toBeFalse();

        hasNoVolumes($this, $app_instance->fresh());
    });

    it('is a shared app managed outside Kumuli CP, which is not deployed at all', function () {
        $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]], 'managed_externally' => true]);
        $app_instance->organization->forceFill(['type' => 'shared'])->save();

        hasNoVolumes($this, $app_instance->fresh());
    });

    it('does not take them from an app that has its own', function () {
        $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);

        $this->get("/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit")
            ->assertInertia(fn ($page) => $page->where('volumes.0.name', 'data'));
    });
});
