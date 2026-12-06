<?php

use App\Jobs\Applications\UpdateLDAPGroups;
use App\Organization;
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
 * The features on the admin's edit page of an app, and the route that overrides the plan's for one of them
 * (docs/instance-settings-plan.md, "Features, and overriding the plan's"): what the app then has is followed up as when
 * the customer chooses it.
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
    $this->base = "/admin/organizations/{$this->appInstance->organization_id}/apps/{$this->appInstance->id}";
});

function storedFeatureOf($test, string $name): ?array
{
    return $test->appInstance->fresh()->setting("features.{$name}");
}

it('is given the features, with what the plan says and what the app has', function () {
    $this->actingAs($this->user)->get("{$this->base}/edit")->assertInertia(fn ($page) => $page
        ->where('instance_settings.features', fn ($features) => collect($features)->pluck('plan_status', 'name')->all() === Fixtures::planFeatures())
        ->where('instance_settings.features', fn ($features) => collect($features)->every(fn ($feature) => $feature['overridden'] === false)));
});

describe('overriding', function () {
    it('turns on a feature the plan has off, and follows it up as the customer\'s choice is', function () {
        Bus::fake();
        Queue::fake();

        $this->actingAs($this->user)
            ->put("{$this->base}/features/disabled-feature", ['override' => true, 'status' => 'enabled'])
            ->assertRedirect("{$this->base}/edit")
            ->assertSessionHas('success');

        expect(storedFeatureOf($this, 'disabled-feature'))->toMatchArray(['status' => 'enabled', 'override' => true, 'settings' => []]);
        Bus::assertDispatched(UpdateLDAPGroups::class);
    });

    it('does not follow up an override that changes nothing the app has', function () {
        Bus::fake();
        Queue::fake();

        $this->actingAs($this->user)->put("{$this->base}/features/enabled-feature", ['override' => true, 'status' => 'enabled'])->assertSessionHasNoErrors();

        expect(storedFeatureOf($this, 'enabled-feature')['override'])->toBeTrue();
        Bus::assertNotDispatched(UpdateLDAPGroups::class);
    });

    it('gives a feature back, and follows that up', function () {
        Bus::fake();
        Queue::fake();
        $this->actingAs($this->user)->put("{$this->base}/features/disabled-feature", ['override' => true, 'status' => 'enabled']);

        $this->actingAs($this->user)
            ->put("{$this->base}/features/disabled-feature", ['override' => false])
            ->assertSessionHas('success');

        expect(storedFeatureOf($this, 'disabled-feature')['override'])->toBeFalse();
        Bus::assertDispatchedTimes(UpdateLDAPGroups::class, 2);
    });

    it('needs a status to override with, and takes only enabled or disabled', function (array $data) {
        $this->actingAs($this->user)->put("{$this->base}/features/disabled-feature", $data)->assertSessionHasErrors('status');

        expect(storedFeatureOf($this, 'disabled-feature'))->toBeNull();
    })->with([
        'none' => [['override' => true]],
        'one that is none' => [['override' => true, 'status' => 'maybe']],
    ]);

    it('refuses a setting the feature does not declare', function () {
        $this->actingAs($this->user)
            ->put("{$this->base}/features/disabled-feature", ['override' => true, 'status' => 'enabled', 'settings' => ['colour' => 'red']])
            ->assertSessionHasErrors('settings');

        expect(storedFeatureOf($this, 'disabled-feature'))->toBeNull();
    });

    it('is not for a feature the app does not have', function () {
        $this->actingAs($this->user)->put("{$this->base}/features/nope", ['override' => true, 'status' => 'enabled'])->assertNotFound();
    });

    it('is not for another organization\'s app', function () {
        $other = Organization::factory()->create();

        $this->actingAs($this->user)
            ->put("/admin/organizations/{$other->id}/apps/{$this->appInstance->id}/features/disabled-feature", ['override' => true, 'status' => 'enabled'])
            ->assertNotFound();
    });
});
