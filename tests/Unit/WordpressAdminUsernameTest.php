<?php

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppVersion;
use App\Organization;
use App\Support\Facades\Application as ApplicationFacade;

// An instance on a plan with the given configurations: the username is not persistent, so the plan is what sets it
function wordpressInstance(array $configurations): AppInstance
{
    $application = Application::factory()->create(['name' => 'WordPress', 'slug' => 'wordpress']);
    $plan = AppPlan::factory()->create(['application_id' => $application->id]);
    $plan->updateSettings(['configurations' => $configurations]);
    $plan->save();

    return AppInstance::factory()->create([
        'application_id' => $application->id,
        'version_id' => AppVersion::factory()->create(['application_id' => $application->id])->id,
        'organization_id' => Organization::factory()->create()->id,
        'plan_id' => $plan->id,
    ]);
}

it('names the username the WordPress plan sets as the admin', function () {
    $app_instance = wordpressInstance(['wordpress-username' => 'admin']);

    expect(ApplicationFacade::profileFor($app_instance)->adminUsername($app_instance))->toBe('admin');
});

it('falls back to admin when no username is set', function () {
    $app_instance = wordpressInstance([]);

    expect(ApplicationFacade::profileFor($app_instance)->adminUsername($app_instance))->toBe('admin');
});

it('names the username CiviCRM Standalone is set up with as the admin', function () {
    $application = Application::factory()->create(['slug' => 'civicrm-standalone']);
    $make = fn (array $settings) => AppInstance::factory()->create([
        'application_id' => $application->id,
        'version_id' => AppVersion::factory()->create(['application_id' => $application->id])->id,
        'organization_id' => Organization::factory()->create()->id,
        'settings' => $settings,
    ]);

    $default = $make([]);
    $named = $make(['configurations' => ['civicrm-username' => 'root']]);

    expect(ApplicationFacade::profileFor($default)->adminUsername($default))->toBe('admin')
        ->and(ApplicationFacade::profileFor($named)->adminUsername($named))->toBe('root');
});
