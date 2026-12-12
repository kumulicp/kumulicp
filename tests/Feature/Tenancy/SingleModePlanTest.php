<?php

use App\Application;
use App\AppPlan;
use App\Plan;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\Facades\Tenancy;
use App\Support\SingleModePlan;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestSupports;
use Tests\TestCase;

/**
 * In a single-organization install the admin who sets an app plan up is the one who uses it: admin access,
 * self-registration and domains are always on, and every feature is offered when the app is activated.
 */
uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();
    (new TestSupports)->activateDemoApp();

    $this->user = User::where('username', 'demo')->firstOrFail();
    $this->demoApp = Application::where('slug', 'demo_app')->firstOrFail();
    $this->plan = AppPlan::factory()->create([
        'application_id' => $this->demoApp->id,
        'domain_enabled' => false,
        'settings' => [
            'server_type' => 'separate',
            'admin_access' => false,
            'self_registration_enabled' => false,
            'base' => [], 'standard' => [], 'basic' => [], 'storage' => [], 'application' => [],
            'features' => [
                'enabled-feature' => ['name' => 'enabled-feature', 'status' => 'enabled', 'price' => 4],
                'disabled-feature' => ['name' => 'disabled-feature', 'status' => 'disabled'],
            ],
        ],
    ]);
    $this->url = "/admin/apps/{$this->demoApp->slug}/plans/{$this->plan->id}";
});

function planFeatureStatuses(AppPlan $plan): array
{
    return collect(['enabled-feature', 'optional-feature', 'disabled-feature'])
        ->mapWithKeys(fn (string $name) => [$name => $plan->fresh()->featureStatus($name)])
        ->all();
}

describe('in a single-organization install', function () {
    beforeEach(function () {
        useSingleTenancy();
    });

    it('keeps admin access, self-registration and domains on, whatever the plan is saved with', function () {
        $this->actingAs($this->user)->post($this->url, [
            'name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate',
            'admin_access' => false, 'self_registration_enabled' => false, 'domain_enabled' => false,
        ])->assertSessionHasNoErrors();

        $plan = $this->plan->fresh();

        expect($plan->domain_enabled)->toBeTruthy()
            ->and($plan->setting('admin_access'))->toBeTrue()
            ->and($plan->selfRegistrationEnabled())->toBeTrue();
    });

    it('offers every feature of the app, keeping what the plan said of each besides its status', function () {
        $this->actingAs($this->user)->post($this->url, [
            'name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate',
        ])->assertSessionHasNoErrors();

        expect(planFeatureStatuses($this->plan))->toBe([
            'enabled-feature' => 'optional',
            'optional-feature' => 'optional',
            'disabled-feature' => 'optional',
        ])->and($this->plan->fresh()->featureValue('enabled-feature.price'))->toBe(4);
    });

    it('has no features tab, and no features pages', function () {
        $this->actingAs($this->user)->get("{$this->url}/edit")
            ->assertInertia(fn ($page) => $page->where('plan.tabs.features', false));

        $this->actingAs($this->user)->get("{$this->url}/features")->assertNotFound();
        $this->actingAs($this->user)->put("{$this->url}/features", ['features' => []])->assertNotFound();
        $this->actingAs($this->user)->get("/admin/apps/{$this->demoApp->slug}/plans/bulk-edit/features?plans[]={$this->plan->id}")->assertNotFound();
    });

    it('starts a new plan that way', function () {
        $this->actingAs($this->user)->post("/admin/apps/{$this->demoApp->slug}/plans", [
            'name' => 'Another plan', 'description' => 'Another',
        ])->assertRedirect();

        $plan = AppPlan::where('name', 'Another plan')->firstOrFail();

        expect($plan->domain_enabled)->toBeTruthy()
            ->and($plan->setting('admin_access'))->toBeTrue()
            ->and($plan->selfRegistrationEnabled())->toBeTrue()
            ->and(planFeatureStatuses($plan))->toBe(['enabled-feature' => 'optional', 'optional-feature' => 'optional', 'disabled-feature' => 'optional']);
    });

    it('does so for the plan an app is first given', function () {
        Application::where('slug', 'nextcloud')->delete();

        $app = ApplicationFacade::initialize('nextcloud');
        $plan = AppPlan::where('application_id', $app->id)->firstOrFail();

        expect($plan->domain_enabled)->toBeTruthy()
            ->and($plan->setting('admin_access'))->toBeTrue()
            ->and($plan->selfRegistrationEnabled())->toBeTrue();
    });

    it('brings the plans that are already there along, without making them look edited', function () {
        $before = $this->plan->fresh()->updated_at;
        $this->travel(5)->minutes();

        expect(SingleModePlan::enforceAll())->toBeGreaterThanOrEqual(1);

        $plan = $this->plan->fresh();
        expect($plan->domain_enabled)->toBeTruthy()
            ->and(planFeatureStatuses($plan))->toBe(['enabled-feature' => 'optional', 'optional-feature' => 'optional', 'disabled-feature' => 'optional'])
            ->and($plan->updated_at->equalTo($before))->toBeTrue();

        // Nothing left to change
        expect(SingleModePlan::enforceAll())->toBe(0);
    });

    it('makes the plan of the one organization the default, and no other', function () {
        $plan = Tenancy::organization()->plan;
        $other = Plan::factory()->create(['org_type' => $plan->org_type, 'is_default' => true]);
        $plan->forceFill(['is_default' => false])->save();

        expect(SingleModePlan::makeOrganizationPlanDefault())->toBeTrue()
            ->and($plan->fresh()->is_default)->toBeTrue()
            ->and($other->fresh()->is_default)->toBeFalse()
            // Nothing left to change
            ->and(SingleModePlan::makeOrganizationPlanDefault())->toBeFalse();
    });

    it('does so on upgrade', function () {
        $plan = Tenancy::organization()->plan;
        $plan->forceFill(['is_default' => false])->save();

        $this->artisan('upgrade')->assertSuccessful();

        expect($this->plan->fresh()->domain_enabled)->toBeTruthy()
            ->and($this->plan->fresh()->featureStatus('disabled-feature'))->toBe('optional')
            ->and($plan->fresh()->is_default)->toBeTrue();
    });
});

describe('in a multi-tenant install', function () {
    it('leaves them to the plan', function () {
        $organization_plan = Tenancy::organization()->plan;
        $organization_plan->forceFill(['is_default' => false])->save();

        $this->actingAs($this->user)->post($this->url, [
            'name' => 'Plan', 'description' => 'Plan', 'server_type' => 'separate',
            'admin_access' => false, 'self_registration_enabled' => false, 'domain_enabled' => false,
        ])->assertSessionHasNoErrors();

        $plan = $this->plan->fresh();

        expect($plan->domain_enabled)->toBeFalsy()
            ->and($plan->setting('admin_access'))->toBeFalsy()
            ->and($plan->featureStatus('disabled-feature'))->toBe('disabled')
            ->and(SingleModePlan::enforceAll())->toBe(0)
            ->and($organization_plan->fresh()->is_default)->toBeFalse();

        $this->actingAs($this->user)->get("{$this->url}/edit")
            ->assertInertia(fn ($page) => $page->where('plan.tabs.features', true));
    });
});
