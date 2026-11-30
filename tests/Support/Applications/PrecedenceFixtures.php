<?php

namespace Tests\Support\Applications;

use App\AppInstance;
use App\Application as ApplicationModel;
use App\AppPlan;
use App\AppVersion;
use App\Organization;
use App\Services\AppInstanceService;
use App\Support\Facades\Application;

/**
 * Instances of PrecedenceDemoProfile with exactly the settings a test gives them, for the tests that pin which
 * layer a configuration is read from (docs/instance-settings-plan.md, Slice 0).
 */
class PrecedenceFixtures
{
    /**
     * An activated instance whose settings are the ones given, and nothing else (what activation wrote is replaced).
     *
     * @param  array<string, mixed>  $plan_configurations  the plan's `configurations`
     * @param  array<string, mixed>  $settings  the instance's own settings
     * @param  array<string, array<string, mixed>>  $additional_configs  configurations the plan adds to the profile's
     */
    public static function instance(array $plan_configurations = [], array $settings = [], array $additional_configs = []): AppInstance
    {
        Application::register(new PrecedenceDemoProfile);

        $organization = Organization::factory()->create();
        $app = ApplicationModel::where('slug', 'precedence_demo')->first() ?? Application::initialize('precedence_demo');
        Application::roles($app);

        $version = AppVersion::factory()->create(['application_id' => $app->id]);
        $plan = AppPlan::factory()->create([
            'application_id' => $app->id,
            'settings' => [
                'base' => ['price' => 0, 'storage' => 2, 'price_id' => null],
                'basic' => ['max' => 1, 'name' => 'Basic', 'price' => 0, 'amount' => 1, 'storage' => 1, 'price_id' => null],
                'storage' => ['max' => 1, 'price' => 0, 'amount' => 1, 'price_id' => null],
                'standard' => ['max' => 1, 'price' => 0, 'storage' => 1, 'price_id' => null],
                'configurations' => $plan_configurations,
                'additionalConfigs' => $additional_configs,
            ],
        ]);

        $app_instance = Application::activate($organization, $app, $version, $plan)->get();
        $app_instance->settings = $settings;
        $app_instance->save();

        return $app_instance->fresh();
    }

    /**
     * What a configuration is for the instance as it is now. Read through a service made for the instance as it
     * is stored, not the one the application keeps for an id, which holds the model it was first given.
     */
    public static function value(AppInstance $app_instance, string $configuration): mixed
    {
        return (new AppInstanceService($app_instance->fresh()))->configuration($configuration);
    }
}
