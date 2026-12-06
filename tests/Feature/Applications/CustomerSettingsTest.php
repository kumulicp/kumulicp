<?php

use App\AppInstance;
use App\Support\InstanceSettings\CustomerSettings;
use App\Support\InstanceSettings\InstanceSettingsForm;
use Illuminate\Support\Facades\Crypt;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the customer may change of an app, and what they save of it (docs/instance-settings-plan.md, Slice 5): what the
 * app has, which is an admin's override where there is one, and only what they chose.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// The page's fields by name
function customerFields(AppInstance $app_instance): array
{
    return collect(CustomerSettings::fields($app_instance->fresh()))->keyBy('name')->all();
}

function storedChoice(AppInstance $app_instance, string $name): mixed
{
    return AppInstance::find($app_instance->id)->setting("configurations.{$name}");
}

describe('what the page shows', function () {
    it('is the configurations the profile says the customer may change', function () {
        expect(array_keys(customerFields(Fixtures::instance())))->toBe(['custom', 'fixed-custom', 'custom-number', 'custom-flag', 'custom-secret']);
    });

    it('is what the app has: the default, the plan\'s, or what they chose', function () {
        $default = customerFields(Fixtures::instance())['custom'];
        $plan = customerFields(Fixtures::instance(['custom' => 'plan-custom']))['custom'];
        $chosen = customerFields(Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'mine']]))['custom'];

        expect($default)->toMatchArray(['value' => 'default-custom', 'default' => 'default-custom', 'locked' => false, 'chosen' => false])
            ->and($plan)->toMatchArray(['value' => 'plan-custom', 'default' => 'plan-custom', 'chosen' => false])
            ->and($chosen)->toMatchArray(['value' => 'mine', 'default' => 'plan-custom', 'chosen' => true, 'locked' => false]);
    });

    it('is the admin\'s override where there is one, and is not theirs to change', function () {
        $field = customerFields(Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'mine'], 'override' => ['custom' => 'pinned']]))['custom'];

        expect($field)->toMatchArray(['value' => 'pinned', 'locked' => true, 'chosen' => false]);
    });

    it('does not offer to give back what was fixed at activation', function () {
        $field = customerFields(Fixtures::instance(['fixed-custom' => 'plan-value'], ['configurations' => ['fixed-custom' => 'copied']]))['fixed-custom'];

        expect($field)->toMatchArray(['value' => 'copied', 'chosen' => false]);
    });

    it('never sends a password, or a copy of one', function () {
        $secret = Crypt::encryptString('hunter2');
        $fields = customerFields(Fixtures::instance(['custom-secret' => $secret], ['configurations' => ['custom-secret' => $secret]]));

        expect($fields['custom-secret'])->toMatchArray(['value' => InstanceSettingsForm::MASK, 'default' => InstanceSettingsForm::MASK])
            // Not escaped, so that a slash in it cannot hide it
            ->and(json_encode($fields, JSON_UNESCAPED_SLASHES))->not->toContain($secret)
            ->and(customerFields(Fixtures::instance())['custom-secret']['value'])->toBe('');
    });
});

describe('what they save', function () {
    it('is what they changed, as its type is', function () {
        $app_instance = Fixtures::instance();

        CustomerSettings::apply($app_instance, ['custom' => 'mine', 'custom-number' => '7', 'custom-flag' => '1']);

        expect(storedChoice($app_instance, 'custom'))->toBe('mine')
            ->and(storedChoice($app_instance, 'custom-number'))->toBe(7)
            ->and(storedChoice($app_instance, 'custom-flag'))->toBeTrue();
    });

    it('is nothing when they saved a page they changed nothing on', function () {
        $app_instance = Fixtures::instance(['custom' => 'plan-custom']);

        // What the page posts: every value it showed, a password blank
        CustomerSettings::apply($app_instance, ['custom' => 'plan-custom', 'fixed-custom' => 'default-fixed-custom', 'custom-number' => 5, 'custom-flag' => false, 'custom-secret' => '']);

        expect(AppInstance::find($app_instance->id)->settings)->toBe([]);
    });

    it('does not rewrite what they chose before', function () {
        $app_instance = Fixtures::instance([], ['configurations' => ['custom' => 'mine']]);

        CustomerSettings::apply($app_instance, ['custom' => 'mine', 'custom-number' => 5]);

        expect(AppInstance::find($app_instance->id)->settings)->toBe(['configurations' => ['custom' => 'mine']]);
    });

    it('does not change what an admin overrode', function () {
        $app_instance = Fixtures::instance([], ['override' => ['custom' => 'pinned']]);

        CustomerSettings::apply($app_instance, ['custom' => 'mine']);

        expect(storedChoice($app_instance, 'custom'))->toBeNull();
    });

    it('stores a password encrypted, and leaves it as it is when blank', function () {
        $app_instance = Fixtures::instance();

        CustomerSettings::apply($app_instance, ['custom-secret' => 'hunter2']);
        $stored = storedChoice($app_instance, 'custom-secret');
        CustomerSettings::apply($app_instance, ['custom-secret' => '']);

        expect(Crypt::decryptString($stored))->toBe('hunter2')
            ->and(storedChoice($app_instance, 'custom-secret'))->toBe($stored);
    });

    it('is not for a name they may not change', function () {
        $app_instance = Fixtures::instance();

        CustomerSettings::apply($app_instance, ['plain' => 'x', 'fixed' => 'y', 'nope' => 'z']);

        expect(AppInstance::find($app_instance->id)->settings)->toBe([]);
    });

    it('is written beside what else the instance holds, as it is stored now', function () {
        $app_instance = Fixtures::instance();
        $stale = AppInstance::find($app_instance->id);

        $app_instance->updateSetting('availability.since', '2026-01-01');
        CustomerSettings::apply($stale, ['custom' => 'mine']);

        expect(AppInstance::find($app_instance->id)->settings)->toEqual(['availability' => ['since' => '2026-01-01'], 'configurations' => ['custom' => 'mine']]);
    });
});

describe('giving a choice back', function () {
    it('takes it off, so that the plan\'s shows again', function () {
        $app_instance = Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'mine', 'custom-number' => 9]]);

        CustomerSettings::apply($app_instance, [], ['custom']);

        expect(storedChoice($app_instance, 'custom'))->toBeNull()
            ->and(storedChoice($app_instance, 'custom-number'))->toBe(9)
            ->and(customerFields($app_instance)['custom']['value'])->toBe('plan-custom');
    });

    it('does not take off what was fixed at activation, or what is not theirs', function () {
        $app_instance = Fixtures::instance([], ['configurations' => ['fixed-custom' => 'copied', 'plain' => 'dead']]);

        CustomerSettings::apply($app_instance, [], ['fixed-custom', 'plain']);

        expect(storedChoice($app_instance, 'fixed-custom'))->toBe('copied')
            ->and(storedChoice($app_instance, 'plain'))->toBe('dead');
    });

    it('wins over a value posted for the same name', function () {
        $app_instance = Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'mine']]);

        CustomerSettings::apply($app_instance, ['custom' => 'other'], ['custom']);

        expect(storedChoice($app_instance, 'custom'))->toBeNull();
    });
});
