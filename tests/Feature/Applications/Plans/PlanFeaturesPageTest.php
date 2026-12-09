<?php

use App\Support\InstanceSettings\FeatureSettings;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;
use Tests\Support\Concerns\TestsApplicationLifecycle;
use Tests\Support\Concerns\TestsWithServerInterfaces;
use Tests\Support\TestSupports;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
uses(TestsApplicationLifecycle::class, TestsWithServerInterfaces::class);

/**
 * The features on the plan's page, and what they share with the app's (docs/app-plan-settings-plan.md, Slice 4): the
 * settings of a feature in one shape, and how many apps on the plan have an override of each feature.
 */
afterEach(function () {
    $this->restoreServerInterfaces();
});

beforeEach(function () {
    $this->setupFakeServerInterfaces();
    $this->fakeNotificationsAndMail();

    (new TestSupports)->seed();

    $this->user = User::find(1);
    $this->appInstance = $this->activeDemoApp();
    $this->appInstance->status = 'active';
    $this->appInstance->save();
    $this->appInstance->plan->updateSettings([
        'features' => collect(Fixtures::planFeatures())->mapWithKeys(fn (string $status, string $name) => [
            $name => ['name' => $name, 'status' => $status, 'price' => null, 'price_id' => null, 'settings' => []],
        ])->all(),
    ]);
    $this->appInstance->plan->save();
    $this->plan = $this->appInstance->plan;
    $this->planUrl = "/admin/apps/{$this->appInstance->application->slug}/plans/{$this->plan->id}/features";
});

describe('the settings of a feature', function () {
    it('come out by name, from a map or a list, as a configuration is defined', function () {
        $map = FeatureSettings::schema(['api_url' => ['type' => 'text', 'input_type' => 'text', 'name' => 'api_url', 'label' => 'URL']]);
        $list = FeatureSettings::schema([['name' => 'api_url', 'label' => 'URL']]);

        expect($map['api_url'])->toMatchArray(['name' => 'api_url', 'label' => 'URL', 'type' => 'string', 'secret' => false])
            ->and(array_keys($list))->toBe(['api_url']);
    });

    it('are secret when they say so or are a password, and keep a type of a number or a switch', function () {
        $schema = FeatureSettings::schema([
            'token' => ['input_type' => 'password'],
            'key' => ['secret' => true, 'label' => 'Key'],
            'limit' => ['type' => 'int'],
            'flag' => ['type' => 'bool'],
        ]);

        expect($schema['token'])->toMatchArray(['type' => 'password', 'secret' => true, 'label' => 'Token'])
            ->and($schema['key']['type'])->toBe('password')
            ->and($schema['limit']['type'])->toBe('int')
            ->and($schema['flag']['type'])->toBe('bool');
    });

    it('leave out an entry that has no name', function () {
        expect(FeatureSettings::schema([['label' => 'Nameless']]))->toBe([]);
    });
});

describe('the apps that override a feature', function () {
    it('are counted for each feature, with the apps on the plan', function () {
        Bus::fake();
        Queue::fake();

        $this->actingAs($this->user)->put("/admin/organizations/{$this->appInstance->organization_id}/apps/{$this->appInstance->id}/features/disabled-feature", ['override' => true, 'status' => 'enabled'])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->get($this->planUrl)->assertInertia(fn ($page) => $page
            ->component('Admin/Applications/Plans/PlanFeatures')
            ->where('overriding.apps', 1)
            ->where('overriding.own', ['disabled-feature' => 1]));
    });

    it('are listed for one feature, with a link to each', function () {
        Bus::fake();
        Queue::fake();

        $this->actingAs($this->user)->put("/admin/organizations/{$this->appInstance->organization_id}/apps/{$this->appInstance->id}/features/disabled-feature", ['override' => true, 'status' => 'enabled']);

        $this->actingAs($this->user)->getJson("{$this->planUrl}/disabled-feature/instances")
            ->assertOk()
            ->assertJsonPath('0.id', $this->appInstance->id)
            ->assertJsonPath('0.url', route('organizations.app.edit', ['organization' => $this->appInstance->organization_id, 'app' => $this->appInstance->id]));

        $this->actingAs($this->user)->getJson("{$this->planUrl}/enabled-feature/instances")->assertOk()->assertExactJson([]);
    });

    it('are none when every app follows the plan', function () {
        $this->actingAs($this->user)->get($this->planUrl)->assertInertia(fn ($page) => $page->where('overriding.own', []));
    });
});
