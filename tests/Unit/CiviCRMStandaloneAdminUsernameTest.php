<?php

use App\AppInstance;
use App\Application;
use App\AppVersion;
use App\Organization;
use App\Support\Facades\Application as ApplicationFacade;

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
