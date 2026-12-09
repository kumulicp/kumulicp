<?php

use App\Support\Volumes\Volumes;
use App\User;
use Illuminate\Support\Arr;
use Tests\Support\Applications\VolumeFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * The admin's form for a plan's volumes: the defaults an app gets when it says nothing itself. A change never
 * moves a volume that is in use.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();
    $this->actingAs(User::find(1));
});

// AppPlan::updateSetting takes a key as it is, not a path
function planSets($app_instance, string $path, mixed $value): void
{
    $plan = $app_instance->plan;
    $settings = $plan->settings;
    Arr::set($settings, $path, $value);
    $plan->settings = $settings;
    $plan->save();
}

function planVolumeUrl($app_instance, string $volume): string
{
    return "/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan_id}/volumes/{$volume}";
}

it('shows each volume of the app on the plan page, with what the plan says', function () {
    $app_instance = Fixtures::instance('nextcloud');
    planSets($app_instance, 'volumes.redis-master.storage_class', 'fast');

    $this->get("/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan_id}/configurations")
        ->assertInertia(fn ($page) => $page
            ->where('volumes.0.name', 'data')
            ->where('volumes.0.follows_quota', true)
            ->where('volumes.1.name', 'redis-master')
            ->where('volumes.1.own.storage_class', 'fast')
            ->where('volumes.1.effective.size', 8));
});

it('writes the plan\'s defaults, and forgets what is blank', function () {
    $app_instance = Fixtures::instance('nextcloud');
    planSets($app_instance, 'volumes.redis-master.size', 3);

    $this->put(planVolumeUrl($app_instance, 'redis-master'), ['enabled' => true, 'size' => null, 'storage_class' => 'fast', 'access_mode' => 'ReadWriteOnce'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $plan = $app_instance->plan->fresh();

    expect($plan->setting('volumes.redis-master.storage_class'))->toBe('fast')
        ->and($plan->setting('volumes.redis-master.enabled'))->toBeTrue()
        ->and($plan->setting('volumes.redis-master.size'))->toBeNull();
});

it('gives a volume that is not in use what the plan now says', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(planVolumeUrl($app_instance, 'redis-master'), ['enabled' => true, 'storage_class' => 'fast'])->assertSessionHasNoErrors();

    $volume = Volumes::for($app_instance->fresh())->get('redis-master');

    expect($volume->enabled())->toBeTrue()->and($volume->storageClass())->toBe('fast');
});

it('does not move a volume that is in use', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);
    planSets($app_instance, 'volumes.data.storage_class', 'fast');

    // The plan changes its class, and turns the volume off
    $this->put(planVolumeUrl($app_instance, 'data'), ['enabled' => false, 'storage_class' => 'slow', 'access_mode' => 'ReadWriteMany'])
        ->assertSessionHasNoErrors();

    $volume = Volumes::for($app_instance->fresh())->get('data');

    expect($volume->enabled())->toBeTrue()
        ->and($volume->storageClass())->toBe('fast')
        ->and($volume->accessMode())->toBe('ReadWriteOnce');
});

it('refuses what a volume can not have, and a volume the app does not have', function (string $volume, array $values, ?string $key) {
    $app_instance = Fixtures::instance('nextcloud');

    $response = $this->put(planVolumeUrl($app_instance, $volume), $values);

    $key ? $response->assertSessionHasErrors($key) : $response->assertNotFound();
})->with([
    'a size for the volume that follows the quota' => ['data', ['size' => 5], 'size'],
    'a class that is not a name' => ['redis-master', ['storage_class' => 'Not A Name'], 'storage_class'],
    'an access mode that does not exist' => ['redis-master', ['access_mode' => 'Sometimes'], 'access_mode'],
    'a volume the app does not have' => ['nope', ['enabled' => true], null],
]);

it('says of each volume what an app on the plan that says nothing itself gets', function () {
    $app_instance = Fixtures::instance('nextcloud');
    planSets($app_instance, 'volumes.redis-master', ['enabled' => true, 'size' => 3, 'storage_class' => 'fast']);
    $plan_volume = Volumes::forPlan($app_instance->plan->fresh())->get('redis-master');
    $instance_volume = Volumes::for($app_instance->fresh())->get('redis-master');

    expect([$plan_volume->enabled(), $plan_volume->size(), $plan_volume->storageClass(), $plan_volume->accessMode()])
        ->toBe([$instance_volume->enabled(), $instance_volume->size(), $instance_volume->storageClass(), $instance_volume->accessMode()])
        ->toBe([true, 3, 'fast', null]);
});

it('writes a plan setting given by a path as a path', function () {
    $app_instance = Fixtures::instance('nextcloud');
    $plan = $app_instance->plan;

    $plan->updateSetting('volumes.data.storage_class', 'fast');

    expect($plan->fresh()->settings['volumes'])->toBe(['data' => ['storage_class' => 'fast']])
        // No key of that name (toHaveKey would read it as a path)
        ->and(array_key_exists('volumes.data.storage_class', $plan->fresh()->settings))->toBeFalse();
});

describe('the generic app', function () {
    it('has its plan\'s items as the plan\'s volumes', function () {
        $additional = collect(['name', 'mountPath', 'size'])->mapWithKeys(fn ($field) => ["persistence-1-{$field}" => ['name' => "persistence-1-{$field}", 'type' => 'string', 'persistent' => false, 'additional' => true, 'default' => null]])->all();
        $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true, 'persistence-1-name' => 'uploads', 'persistence-1-mountPath' => '/uploads'], additional_configs: $additional);

        $this->get("/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan_id}/configurations")
            ->assertInertia(fn ($page) => $page
                ->where('volumes.0.name', 'data')
                ->where('volumes.1.name', 'uploads')
                ->where('volumes.1.size_settable', true)
                ->has('configs.persistence-1-mountPath'));
    });

    it('fixes an item\'s size when the plan gives it one', function () {
        $app_instance = Fixtures::instance('generic', ['persistence-enabled' => true]);

        $this->put(planVolumeUrl($app_instance, 'data'), ['size' => 6])->assertSessionHasNoErrors();

        $volume = Volumes::for($app_instance->fresh())->get('data');

        expect($volume->followsQuota())->toBeFalse()->and($volume->size())->toBe(6);
    });
});

it('gives the plan\'s volume that follows the quota a sizing, and forgets it when it is blank', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(planVolumeUrl($app_instance, 'data'), ['sizing' => 'usage'])->assertSessionHasNoErrors();
    expect(Volumes::for($app_instance->fresh())->get('data')->sizing())->toBe('usage');

    $this->put(planVolumeUrl($app_instance, 'data'), ['sizing' => null])->assertSessionHasNoErrors();
    expect(Volumes::for($app_instance->fresh())->get('data')->sizing())->toBe('quota');
});

it('does not take a sizing for a volume that has a size of its own', function () {
    $app_instance = Fixtures::instance('nextcloud');

    $this->put(planVolumeUrl($app_instance, 'redis-master'), ['sizing' => 'usage'])->assertSessionHasErrors('sizing');
});
