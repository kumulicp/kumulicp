<?php

use App\AppInstance;
use App\Support\InstanceSettings\CustomerSettings;
use App\Support\InstanceSettings\InstanceSettingsForm;
use App\Support\InstanceSettings\PredefinedValues;
use App\Support\InstanceSettings\SettingValue;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the pages say of a setting whose plan text holds a predefined value (docs/predefined-setting-values-plan.md,
 * Slice 2): the app has its own value, and it is the plan's text that is compared with the plan's.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function predefinedFormFields(AppInstance $app_instance): array
{
    return collect(InstanceSettingsForm::groups($app_instance->fresh()))->flatMap(fn (array $group) => $group['items'])->keyBy('name')->all();
}

function predefinedCustomerFields(AppInstance $app_instance): array
{
    return collect(CustomerSettings::fields($app_instance->fresh()))->keyBy('name')->all();
}

describe('the admin\'s page', function () {
    it('shows the value the app has, and what the plan says for it, filled in', function () {
        $app_instance = Fixtures::instance(['plain' => '{domain}']);
        $field = predefinedFormFields($app_instance)['plain'];

        expect($field['value'])->toBe($app_instance->domain())
            ->and($field['plan'])->toBe($app_instance->domain())
            ->and($field['source'])->toBe(SettingValue::PLAN)
            ->and($field['differs'])->toBeFalse();
    });

    it('does not say a persistent setting differs from the plan when it is the plan\'s text', function () {
        $app_instance = Fixtures::instance(['fixed' => '{url}'], ['configurations' => ['fixed' => '{url}']]);
        $field = predefinedFormFields($app_instance)['fixed'];

        expect($field)->toMatchArray(['source' => SettingValue::INSTANCE, 'value' => $app_instance->address(), 'plan' => $app_instance->address(), 'differs' => false]);
    });

    it('says a persistent setting differs from the plan when the text is not the plan\'s', function () {
        $app_instance = Fixtures::instance(['fixed' => '{url}'], ['configurations' => ['fixed' => '{url}/old']]);

        expect(predefinedFormFields($app_instance)['fixed']['differs'])->toBeTrue();
    });
});

describe('the customer\'s page', function () {
    it('shows the value the app has, and what the plan gives, filled in', function () {
        $app_instance = Fixtures::instance(['custom' => '{domain}']);

        expect(predefinedCustomerFields($app_instance)['custom'])->toMatchArray(['value' => $app_instance->domain(), 'default' => $app_instance->domain(), 'chosen' => false]);
    });

    it('keeps what they chose as they typed it', function () {
        $app_instance = Fixtures::instance(['custom' => '{domain}'], ['configurations' => ['custom' => '{domain}']]);

        expect(predefinedCustomerFields($app_instance)['custom'])->toMatchArray(['value' => '{domain}', 'default' => $app_instance->domain(), 'chosen' => true]);
    });

    it('writes nothing for the value the page showed them when they save it unchanged', function () {
        $app_instance = Fixtures::instance(['custom' => '{domain}']);

        CustomerSettings::apply($app_instance, ['custom' => $app_instance->domain()]);

        expect($app_instance->fresh()->setting('configurations.custom'))->toBeNull();
    });
});

describe('a token in a value', function () {
    it('is found where it would be filled in', function () {
        expect(PredefinedValues::hasTokens('{url}/wp'))->toBeTrue()
            ->and(PredefinedValues::hasTokens('{{url}}'))->toBeTrue()
            ->and(PredefinedValues::hasTokens('{url}', ['domain']))->toBeFalse()
            ->and(PredefinedValues::hasTokens('{nope} {"a": 1}'))->toBeFalse()
            ->and(PredefinedValues::hasTokens('plain'))->toBeFalse()
            ->and(PredefinedValues::hasTokens(['{url}']))->toBeFalse()
            ->and(PredefinedValues::hasTokens(null))->toBeFalse();
    });
});
