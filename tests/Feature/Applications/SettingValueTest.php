<?php

use App\AppInstance;
use App\Services\AppInstanceService;
use App\Support\InstanceSettings\SettingValue;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * SettingValue: the value of a configuration, the layer it comes from, and what every layer holds
 * (docs/instance-settings-plan.md, Slice 1). What it resolves to is what ConfigurationPrecedenceTest pins for
 * AppInstanceService::configuration(), which answers with it: nothing about which layer wins changes.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function settingValue(AppInstance $app_instance, string $name): SettingValue
{
    return SettingValue::for($app_instance->fresh(), $name);
}

describe('where a value comes from', function () {
    it('is the default when nothing else holds one', function () {
        $setting = settingValue(Fixtures::instance(), 'plain');

        expect($setting->source)->toBe(SettingValue::PROFILE)
            ->and($setting->value)->toBe('default-plain')
            ->and($setting->has())->toBeTrue();
    });

    it('is the plan\'s over the default', function () {
        $setting = settingValue(Fixtures::instance(['plain' => 'plan-plain']), 'plain');

        expect($setting->source)->toBe(SettingValue::PLAN)
            ->and($setting->value)->toBe('plan-plain');
    });

    it('is the admin\'s pin over the plan\'s', function () {
        $setting = settingValue(Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned']]), 'plain');

        expect($setting->source)->toBe(SettingValue::PIN)
            ->and($setting->value)->toBe('pinned');
    });

    it('is the instance\'s own value over the plan\'s, for a persistent one', function () {
        $setting = settingValue(Fixtures::instance(['fixed' => 'plan-fixed'], ['configurations' => ['fixed' => 'copied']]), 'fixed');

        expect($setting->source)->toBe(SettingValue::INSTANCE)
            ->and($setting->value)->toBe('copied');
    });

    it('is the customer\'s value, and the admin\'s pin over it, for a personalized one', function () {
        $customers = settingValue(Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'customer']]), 'custom');
        $pinned = settingValue(Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'customer'], 'override' => ['custom' => 'pinned']]), 'custom');

        expect([$customers->source, $customers->value])->toBe([SettingValue::INSTANCE, 'customer'])
            ->and([$pinned->source, $pinned->value])->toBe([SettingValue::PIN, 'pinned']);
    });

    it('is a null that is stored, and not what is under it', function () {
        $setting = settingValue(Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => null]]), 'plain');

        expect($setting->source)->toBe(SettingValue::PIN)
            ->and($setting->value)->toBeNull()
            ->and($setting->layers[SettingValue::PIN])->toBe(['value' => null]);
    });

    it('is nothing when no layer holds a value', function () {
        $setting = settingValue(Fixtures::instance(), 'nope');

        expect($setting->source)->toBe(SettingValue::NONE)
            ->and($setting->value)->toBeNull()
            ->and($setting->has())->toBeFalse();
    });

    // A name needs no declaring to have a value: the plan and the instance can hold one for any
    it('reads a name that no profile declares', function () {
        $setting = settingValue(Fixtures::instance(['nope' => 'plan-nope'], ['override' => ['nope' => 'pinned']]), 'nope');

        expect($setting->source)->toBe(SettingValue::PIN)
            ->and($setting->value)->toBe('pinned')
            ->and($setting->layers[SettingValue::PROFILE])->toBeNull();
    });
});

describe('what every layer holds', function () {
    it('shows a value that is held and not read', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['configurations' => ['plain' => 'dead']]);

        $plain = settingValue($app_instance, 'plain');

        // `plain` has a value of the instance's own, which nothing reads
        expect($plain->source)->toBe(SettingValue::PLAN)
            ->and($plain->layers[SettingValue::INSTANCE])->toBe(['value' => 'dead'])
            ->and($plain->reads(SettingValue::INSTANCE))->toBeFalse();
    });

    it('shows a pin on a persistent configuration, which is read', function () {
        $app_instance = Fixtures::instance(['fixed' => 'plan-fixed'], ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'pinned']]);

        $fixed = settingValue($app_instance, 'fixed');

        expect($fixed->source)->toBe(SettingValue::PIN)
            ->and($fixed->value)->toBe('pinned')
            ->and($fixed->beneath())->toBe(['source' => SettingValue::INSTANCE, 'value' => 'copied']);
    });

    it('holds nothing where a layer has no key', function () {
        $setting = settingValue(Fixtures::instance(['plain' => 'plan-plain']), 'plain');

        expect($setting->layers)->toBe([
            SettingValue::PIN => null,
            SettingValue::INSTANCE => null,
            SettingValue::PLAN => ['value' => 'plan-plain'],
            SettingValue::PROFILE => ['value' => 'default-plain'],
        ]);
    });

    it('says which layers are read for each kind of configuration', function (string $name, array $read) {
        $setting = settingValue(Fixtures::instance(), $name);

        $reads = array_values(array_filter(SettingValue::LAYERS, fn (string $layer) => $setting->reads($layer)));

        expect($reads)->toBe($read);
    })->with([
        'neither flag' => ['plain', [SettingValue::PIN, SettingValue::PLAN, SettingValue::PROFILE]],
        'persistent' => ['fixed', [SettingValue::PIN, SettingValue::INSTANCE, SettingValue::PLAN, SettingValue::PROFILE]],
        'personalized' => ['custom', [SettingValue::PIN, SettingValue::INSTANCE, SettingValue::PLAN, SettingValue::PROFILE]],
        'both' => ['fixed-custom', [SettingValue::PIN, SettingValue::INSTANCE, SettingValue::PLAN, SettingValue::PROFILE]],
    ]);
});

describe('what is beneath a pin', function () {
    it('is the layer a reset shows, and its value', function (array $plan, array $settings, string $source, mixed $value) {
        $setting = settingValue(Fixtures::instance($plan, $settings + ['override' => ['custom' => 'pinned']]), 'custom');

        expect($setting->source)->toBe(SettingValue::PIN)
            ->and($setting->beneath())->toBe(['source' => $source, 'value' => $value]);
    })->with([
        'the customer\'s value' => [['custom' => 'plan-custom'], ['configurations' => ['custom' => 'customer']], SettingValue::INSTANCE, 'customer'],
        'the plan\'s' => [['custom' => 'plan-custom'], [], SettingValue::PLAN, 'plan-custom'],
        'the default' => [[], [], SettingValue::PROFILE, 'default-custom'],
    ]);

    it('is what is read, so not a value of the instance\'s own that nothing reads', function () {
        $setting = settingValue(Fixtures::instance(['plain' => 'plan-plain'], ['configurations' => ['plain' => 'dead'], 'override' => ['plain' => 'pinned']]), 'plain');

        expect($setting->beneath())->toBe(['source' => SettingValue::PLAN, 'value' => 'plan-plain']);
    });

    it('is nothing when no layer is under it', function () {
        $setting = settingValue(Fixtures::instance([], ['override' => ['nope' => 'pinned']]), 'nope');

        expect($setting->beneath())->toBe(['source' => SettingValue::NONE, 'value' => null]);
    });
});

describe('the flags', function () {
    it('are the profile\'s', function () {
        $app_instance = Fixtures::instance();

        expect([settingValue($app_instance, 'plain')->persistent, settingValue($app_instance, 'plain')->personalized])->toBe([false, false])
            ->and([settingValue($app_instance, 'fixed')->persistent, settingValue($app_instance, 'fixed')->personalized])->toBe([true, false])
            ->and([settingValue($app_instance, 'custom')->persistent, settingValue($app_instance, 'custom')->personalized])->toBe([false, true]);
    });

    it('are the plan\'s for a configuration it adds, as far as persistent goes', function () {
        $app_instance = Fixtures::instance([], [], ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => true, 'personalized' => true]]);

        expect([settingValue($app_instance, 'extra')->persistent, settingValue($app_instance, 'extra')->personalized])->toBe([true, false]);
    });
});

describe('what AppInstanceService::configuration() answers', function () {
    it('is the value', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned']]);

        expect((new AppInstanceService($app_instance))->configuration('plain'))->toBe('pinned');
    });

    it('throws for what it is asked to find and no layer holds, and answers null otherwise', function () {
        $app_instance = Fixtures::instance();
        $service = new AppInstanceService($app_instance);

        expect($service->configuration('nope'))->toBeNull()
            ->and(fn () => $service->configuration('nope', true))->toThrow(Exception::class, 'Could not obtain');
    });
});
