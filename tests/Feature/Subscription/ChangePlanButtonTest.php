<?php

use App\Plan;
use App\User;
use Illuminate\Support\Facades\Facade;

// Feature/Subscription's global beforeEach in Pest.php seeds, activates the demo app and acts as the demo user.

// What the plans page says about the base plan, from a request of its own: the test container keeps the
// user and organization it loaded, which would hide a change to the plans
function basePlanRow($test): array
{
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();
    $test->actingAs(User::findOrFail($test->user->id));

    $props = $test->get('/subscription/plans')->assertOk()->viewData('page')['props'];

    return collect($props['plans'])->firstWhere('type', 'base');
}

it('offers to change the base plan only when there is another plan to change to', function () {
    $organization = $this->user->organization;

    // Only the current plan has the organization's type: nothing to change to
    Plan::query()->whereKeyNot($organization->plan->id)->update(['archive' => 1]);
    Plan::whereKey($organization->plan->id)->update(['org_type' => $organization->type, 'archive' => 0]);

    // Seen by the page as the one plan, and not as none
    expect(basePlanRow($this)['can']['change_plan'])->toBeFalse();

    // One the organization's demo app fits in, or its usage would make the plan unavailable
    Plan::factory()->create([
        'name' => 'Premium Plan',
        'org_type' => $organization->type,
        'app_plans' => ['demo_app' => ['max' => 1, 'plans' => 'enabled']],
        'payment_enabled' => false,
        'archive' => false,
    ]);

    expect(basePlanRow($this)['can']['change_plan'])->toBeTrue();
});
