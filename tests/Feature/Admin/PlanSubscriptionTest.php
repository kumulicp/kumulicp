<?php

use App\Application;
use App\AppPlan;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestSupports;
use Tests\TestCase;

/**
 * What organizations pay for with an app plan is on its own tab: the plan's settings tab keeps what the app
 * is given, and a single-organization install, where nobody subscribes, has no such tab and no limits.
 */
uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();

    $this->admin = User::find(1);
    $this->application = Application::factory()->create(['slug' => 'sub-app']);
    $this->plan = AppPlan::factory()->create(['application_id' => $this->application->id]);
    $this->base = "/admin/apps/{$this->application->slug}/plans/{$this->plan->id}";
});

function subscriptionPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'payment_enabled' => true,
        'expires_after' => 30,
        'trial_for' => 14,
        'displayed_features' => [['name' => 'Backups', 'description' => 'Every night']],
        'basic' => ['amount' => 5],
        'storage' => ['amount' => 2],
        'prices' => [
            'base' => ['USD' => ['amount' => 12.5, 'price_id' => 'price_base']],
            'standard' => ['USD' => ['amount' => 3, 'price_id' => 'price_standard']],
        ],
    ], $overrides);
}

function settingsPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'Renamed',
        'description' => 'Changed',
        'domain_enabled' => true,
        'domain_max' => 4,
        'base' => ['storage' => 20, 'max' => 7],
        'standard' => ['storage' => 3, 'max' => 50],
        'basic' => ['storage' => 1, 'max' => 100],
        'storage' => ['max' => 30],
    ], $overrides);
}

describe('in a multi-tenant install', function () {
    it('has a subscription tab on the plan', function () {
        $this->actingAs($this->admin)
            ->get("{$this->base}/subscription")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Applications/Plans/PlanSubscription')
                ->where('plan.tabs.subscription', true));

        $this->actingAs($this->admin)
            ->get("{$this->base}/edit")
            ->assertInertia(fn ($page) => $page->where('plan.tabs.subscription', true));
    });

    it('saves what organizations pay for', function () {
        $this->actingAs($this->admin)
            ->put("{$this->base}/subscription", subscriptionPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect("{$this->base}/subscription");

        $plan = $this->plan->fresh();

        expect($plan->payment_enabled)->toBeTruthy()
            ->and($plan->setting('expires_after'))->toBe(30)
            ->and($plan->setting('trial_for'))->toBe(14)
            ->and($plan->setting('basic.amount'))->toBe(5)
            ->and($plan->setting('storage.amount'))->toBe(2)
            ->and($plan->features)->toBe([['name' => 'Backups', 'description' => 'Every night']])
            ->and((float) $plan->amountFor('base', 'USD'))->toBe(12.5)
            ->and((float) $plan->amountFor('standard', 'USD'))->toBe(3.0);
    });

    it('leaves what organizations pay for alone when the settings tab is saved', function () {
        $this->actingAs($this->admin)->put("{$this->base}/subscription", subscriptionPayload())->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post($this->base, settingsPayload())->assertSessionHasNoErrors();

        $plan = $this->plan->fresh();

        expect($plan->name)->toBe('Renamed')
            ->and($plan->setting('base.storage'))->toBe(20)
            ->and($plan->setting('standard.max'))->toBe(50)
            ->and($plan->domain_max)->toBe(4)
            ->and($plan->payment_enabled)->toBeTruthy()
            ->and($plan->setting('trial_for'))->toBe(14)
            ->and($plan->setting('basic.amount'))->toBe(5)
            ->and($plan->features)->toBe([['name' => 'Backups', 'description' => 'Every night']])
            ->and((float) $plan->amountFor('base', 'USD'))->toBe(12.5);
    });

    it('has no subscription tab on the hidden plan of a shared app', function () {
        $this->plan->forceFill(['hidden' => true])->save();

        $this->actingAs($this->admin)->get("{$this->base}/subscription")->assertNotFound();
    });
});

describe('in a single-organization install', function () {
    beforeEach(function () {
        useSingleTenancy();
    });

    it('has no subscription tab, and no way to reach it', function () {
        $this->actingAs($this->admin)
            ->get("{$this->base}/edit")
            ->assertInertia(fn ($page) => $page->where('plan.tabs.subscription', false));

        $this->actingAs($this->admin)->get("{$this->base}/subscription")->assertNotFound();
        $this->actingAs($this->admin)->put("{$this->base}/subscription", subscriptionPayload())->assertNotFound();
    });

    it('keeps every limit unlimited, whatever is sent', function () {
        $this->actingAs($this->admin)->post($this->base, settingsPayload())->assertSessionHasNoErrors();

        $plan = $this->plan->fresh();

        expect($plan->setting('base.max'))->toBe(0)
            ->and($plan->setting('standard.max'))->toBe(0)
            ->and($plan->setting('basic.max'))->toBe(0)
            ->and($plan->setting('storage.max'))->toBe(0)
            ->and($plan->domain_max)->toBeNull()
            // What the app is given is still the admin's to set
            ->and($plan->setting('base.storage'))->toBe(20)
            ->and($plan->setting('standard.storage'))->toBe(3);
    });
});

it('gives a new plan 10 GB of base storage', function () {
    $application = Application::factory()->create(['slug' => 'fresh-app']);

    $this->actingAs($this->admin)
        ->post("/admin/apps/{$application->slug}/plans/default")
        ->assertSessionHasNoErrors();

    $plan = AppPlan::where('application_id', $application->id)->firstOrFail();

    expect($plan->setting('base.storage'))->toBe(10);
});

it('turns payment off when the subscription is saved without it', function () {
    $this->plan->forceFill(['payment_enabled' => true])->save();

    $this->actingAs($this->admin)->put("/admin/apps/{$this->application->slug}/plans/{$this->plan->id}/subscription", [])
        ->assertSessionHasNoErrors();

    expect($this->plan->fresh()->payment_enabled)->toBeFalsy();
});
