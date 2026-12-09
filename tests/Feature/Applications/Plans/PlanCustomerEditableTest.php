<?php

use App\Support\Facades\Application as ApplicationFacade;
use App\Support\InstanceSettings\ConfigurationDefinition;
use App\Support\InstanceSettings\CustomerSettings;
use App\Support\InstanceSettings\PlanSettingsForm;
use App\Support\InstanceSettings\SettingValue;
use App\User;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * Which settings the customer may change is the plan's to say (docs/app-plan-settings-plan.md, Slice 6): what the plan
 * chose for a setting, else what the profile's definition says. `plain` is the demo profile's, not the customer's;
 * `custom` is.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function chooseEditable($app_instance, array $choices)
{
    $app_instance->plan->updateSettings(['customerEditable' => $choices]);
    $app_instance->plan->save();

    return $app_instance->fresh();
}

describe('what the plan chose', function () {
    it('is the profile\'s flag when the plan says nothing', function () {
        $plan = Fixtures::instance()->plan;

        expect(ConfigurationDefinition::personalized(['personalized' => true], $plan, 'custom'))->toBeTrue()
            ->and(ConfigurationDefinition::personalized(['personalized' => false], $plan, 'plain'))->toBeFalse()
            ->and(ConfigurationDefinition::personalized(null, null, 'unknown'))->toBeFalse();
    });

    it('wins over the profile\'s, either way', function () {
        $app_instance = chooseEditable(Fixtures::instance(), ['plain' => true, 'custom' => false]);

        expect(ConfigurationDefinition::personalized(['personalized' => false], $app_instance->plan, 'plain'))->toBeTrue()
            ->and(ConfigurationDefinition::personalized(['personalized' => true], $app_instance->plan, 'custom'))->toBeFalse();
    });

    it('is read for the setting, so that the app\'s own value counts once the customer may change it', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['configurations' => ['plain' => 'mine']]);

        expect(SettingValue::for($app_instance, 'plain')->value)->toBe('plan-plain');

        $app_instance = chooseEditable($app_instance, ['plain' => true]);

        expect(SettingValue::for($app_instance, 'plain')->value)->toBe('mine');
    });

    it('stops the app\'s own value counting when the plan takes it away', function () {
        $app_instance = Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'mine']]);

        expect(SettingValue::for($app_instance, 'custom')->value)->toBe('mine');

        $app_instance = chooseEditable($app_instance, ['custom' => false]);

        expect(SettingValue::for($app_instance, 'custom')->value)->toBe('plan-custom');
    });

    it('is validated, and so kept, when the customer saves their page', function () {
        $app_instance = Fixtures::instance();
        $rules = fn ($instance) => array_keys(ApplicationFacade::validateConfigurations($instance->application, true, $instance->plan));

        expect($rules($app_instance))->toContain('configurations.custom')->not->toContain('configurations.plain');

        $app_instance = chooseEditable($app_instance, ['plain' => true, 'custom' => false]);

        expect($rules($app_instance))->toContain('configurations.plain')->not->toContain('configurations.custom');
    });

    it('is what the customer\'s page offers', function () {
        $app_instance = Fixtures::instance();

        expect(collect(CustomerSettings::fields($app_instance))->pluck('name')->all())->toContain('custom')->not->toContain('plain');

        $app_instance = chooseEditable($app_instance, ['plain' => true, 'custom' => false]);
        $names = collect(CustomerSettings::fields($app_instance))->pluck('name')->all();

        expect($names)->toContain('plain')->not->toContain('custom');
    });
});

describe('what the form keeps', function () {
    it('is only the choices that differ from the profile\'s', function () {
        $plan = Fixtures::instance()->plan;

        expect(PlanSettingsForm::editable($plan, ['plain' => true, 'custom' => true, 'fixed' => false]))->toBe(['plain' => true]);
    });

    it('leaves out a name the profile does not declare, and is no change when nothing was sent', function () {
        $plan = Fixtures::instance()->plan;

        expect(PlanSettingsForm::editable($plan, ['made-up' => true]))->toBe([])
            ->and(PlanSettingsForm::editable($plan, null))->toBeNull();
    });

    it('is written to the plan, and left as it is when the form sends none', function () {
        $plan = Fixtures::instance()->plan;

        PlanSettingsForm::apply($plan, ['plain' => 'x'], [], ['plain' => true]);
        expect($plan->fresh()->setting('customerEditable'))->toBe(['plain' => true]);

        PlanSettingsForm::apply($plan, ['plain' => 'y'], []);
        expect($plan->fresh()->setting('customerEditable'))->toBe(['plain' => true]);

        PlanSettingsForm::apply($plan, ['plain' => 'y'], [], []);
        expect($plan->fresh()->setting('customerEditable'))->toBe([]);
    });
});

describe('the plan\'s page', function () {
    beforeEach(function () {
        (new TestSupports)->seed();
        $this->user = User::where('username', 'demo')->firstOrFail();
    });

    it('says who may change each of the profile\'s settings, and saves the plan\'s choice', function () {
        $app_instance = Fixtures::instance();
        $url = "/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan->id}/configurations";

        $this->actingAs($this->user)->get($url)->assertInertia(fn ($page) => $page
            ->where('configs.plain.customer_editable', false)
            ->where('configs.custom.customer_editable', true));

        $this->actingAs($this->user)->put($url, ['configurations' => ['plain' => 'x'], 'customerEditable' => ['plain' => true, 'custom' => false]])->assertRedirect();

        expect($app_instance->plan->fresh()->setting('customerEditable'))->toBe(['plain' => true, 'custom' => false]);
    });

    it('turns away a choice that is not a yes or a no', function () {
        $app_instance = Fixtures::instance();
        $url = "/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan->id}/configurations";

        $this->actingAs($this->user)->put($url, ['customerEditable' => ['plain' => 'maybe']])->assertSessionHasErrors('customerEditable.plain');
    });
});
