<?php

use App\AppInstance;
use App\Support\InstanceSettings\InstanceSettingsForm;
use App\Support\InstanceSettings\SettingValue;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * InstanceSettingsForm: what the admin's page shows of an instance's configurations, what it accepts and what it
 * writes (docs/instance-settings-plan.md, Slice 3).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// The fields of the page by name, whatever group they are in
function formFields(AppInstance $app_instance): array
{
    return collect(InstanceSettingsForm::groups($app_instance->fresh()))->flatMap(fn (array $group) => $group['items'])->keyBy('name')->all();
}

function storedPin(AppInstance $app_instance, string $name): mixed
{
    return $app_instance->fresh()->setting("override.{$name}");
}

describe('the groups', function () {
    it('are by the first part of a name, with what is fixed at activation and what the customer edits last', function () {
        $app_instance = Fixtures::instance([], [], [
            'res-cpu' => ['name' => 'res-cpu', 'type' => 'string'],
            'res-memory' => ['name' => 'res-memory', 'type' => 'string'],
        ]);

        $groups = InstanceSettingsForm::groups($app_instance);

        expect(array_column($groups, 'id'))->toBe(['general', 'res', 'install', 'customer'])
            ->and(array_column($groups, 'title'))->toBe(['General', 'Res', 'Install-time', 'Customer-editable'])
            ->and(collect($groups[1]['items'])->pluck('name')->all())->toBe(['res-cpu', 'res-memory'])
            ->and($groups[0]['blurb'])->toBeNull()
            ->and($groups[2]['blurb'])->not->toBeNull();
    });

    it('put a configuration with both flags with the customer\'s', function () {
        $fields = formFields(Fixtures::instance());

        expect([$fields['plain']['group'], $fields['fixed']['group'], $fields['custom']['group'], $fields['fixed-custom']['group']])
            ->toBe(['general', 'install', 'customer', 'customer']);
    });

    it('include the configurations the plan adds', function () {
        $fields = formFields(Fixtures::instance(['extra' => 'plan-extra'], [], ['extra' => ['name' => 'extra', 'type' => 'string']]));

        expect($fields)->toHaveKey('extra')
            ->and($fields['extra'])->toMatchArray(['added' => true, 'plan' => 'plan-extra', 'source' => SettingValue::PLAN]);
    });
});

describe('a field', function () {
    it('says what the value is and where it comes from, and what is under a pin', function () {
        $fields = formFields(Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned']]));

        expect($fields['plain'])->toMatchArray([
            'label' => 'Plain',
            'source' => SettingValue::PIN,
            'value' => 'pinned',
            'pinned' => true,
            'pin' => 'pinned',
            'can_pin' => true,
            'ignored_pin' => false,
            'plan' => 'plan-plain',
            'differs' => true,
            'beneath' => ['source' => SettingValue::PLAN, 'value' => 'plan-plain'],
        ]);
    });

    it('is not different when it is the plan\'s, or the default where the plan has none', function () {
        $fields = formFields(Fixtures::instance(['plain' => 'plan-plain']));

        expect($fields['plain']['differs'])->toBeFalse()
            ->and($fields['plain']['pinned'])->toBeFalse()
            ->and($fields['custom']['plan'])->toBe('default-custom')
            ->and($fields['custom']['differs'])->toBeFalse();
    });

    it('is different when it is the customer\'s or fixed at activation, and not the plan\'s', function () {
        $fields = formFields(Fixtures::instance(['custom' => 'plan-custom', 'fixed' => 'plan-fixed'], ['configurations' => ['custom' => 'customer', 'fixed' => 'plan-fixed']]));

        expect($fields['custom'])->toMatchArray(['source' => SettingValue::INSTANCE, 'value' => 'customer', 'differs' => true])
            ->and($fields['fixed']['differs'])->toBeFalse();
    });

    it('cannot be pinned when the pin would not be read, and says a pin that is held is ignored', function () {
        $fields = formFields(Fixtures::instance(['fixed' => 'plan-fixed'], ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'ignored']]));

        // Changed in the slice that has an override apply to a persistent configuration
        expect($fields['fixed'])->toMatchArray(['can_pin' => false, 'ignored_pin' => true, 'source' => SettingValue::INSTANCE, 'value' => 'copied'])
            ->and($fields['plain']['can_pin'])->toBeTrue();
    });

    it('never shows a password, or the plan\'s or the pin\'s', function () {
        $secret = Crypt::encryptString('hunter2');
        $fields = formFields(Fixtures::instance(['key' => $secret], ['override' => ['key' => $secret]], ['key' => ['name' => 'key', 'type' => 'password']]));

        expect($fields['key'])->toMatchArray(['value' => InstanceSettingsForm::MASK, 'pin' => InstanceSettingsForm::MASK, 'plan' => InstanceSettingsForm::MASK])
            ->and(json_encode($fields['key']))->not->toContain($secret);
    });

    it('shows an empty password as empty', function () {
        $fields = formFields(Fixtures::instance([], [], ['key' => ['name' => 'key', 'type' => 'password']]));

        expect($fields['key']['value'])->toBe('');
    });
});

describe('the rules', function () {
    it('are the profile\'s own, for the names given', function () {
        $app_instance = Fixtures::instance();

        expect(InstanceSettingsForm::rules($app_instance, ['plain', 'custom']))->toBe([
            'pins.plain' => ['nullable', 'string'],
            'pins.custom' => ['nullable', 'string'],
        ]);
    });

    it('have none for a name nothing declares', function () {
        expect(InstanceSettingsForm::rules(Fixtures::instance(), ['nope']))->toBe([]);
    });

    it('take a value that is not text as a value, which is not null', function (string $type, array $validations, array $expected) {
        $app_instance = Fixtures::instance([], [], ['x' => ['name' => 'x', 'type' => $type, 'validations' => $validations]]);

        expect(InstanceSettingsForm::rules($app_instance, ['x']))->toBe(['pins.x' => $expected]);
    })->with([
        'a number' => ['int', ['nullable', 'integer'], ['integer']],
        'a switch' => ['bool', ['nullable', 'boolean'], ['boolean']],
        'a map' => ['yaml', ['nullable', 'array'], ['array']],
        'a map that says nothing' => ['yaml', [], ['array']],
        'JSON' => ['json', ['nullable'], ['json']],
        'text, which may be empty' => ['string', ['nullable', 'string'], ['nullable', 'string']],
    ]);
});

describe('applying pins', function () {
    it('pins each configuration at `override`, as its type is', function () {
        $app_instance = Fixtures::instance([], [], [
            'count' => ['name' => 'count', 'type' => 'int'],
            'flag' => ['name' => 'flag', 'type' => 'bool'],
            'map' => ['name' => 'map', 'type' => 'yaml'],
            'doc' => ['name' => 'doc', 'type' => 'json'],
        ]);

        InstanceSettingsForm::apply($app_instance, ['plain' => 'pinned', 'count' => '7', 'flag' => 'on', 'map' => ['a' => 'b'], 'doc' => '{"x":1}'], []);

        expect(storedPin($app_instance, 'plain'))->toBe('pinned')
            ->and(storedPin($app_instance, 'count'))->toBe(7)
            ->and(storedPin($app_instance, 'flag'))->toBeTrue()
            ->and(storedPin($app_instance, 'map'))->toBe(['a' => 'b'])
            ->and(storedPin($app_instance, 'doc'))->toBe(['x' => 1]);
    });

    it('pins a value that equals the plan\'s, which keeps it when the plan changes', function () {
        $app_instance = Fixtures::instance(['plain' => 'same']);

        InstanceSettingsForm::apply($app_instance, ['plain' => 'same'], []);

        expect(storedPin($app_instance, 'plain'))->toBe('same');
    });

    it('takes a pin off, and leaves the others', function () {
        $app_instance = Fixtures::instance([], ['override' => ['plain' => 'one', 'custom' => 'two', 'chart' => ['name' => 'release']]]);

        InstanceSettingsForm::apply($app_instance, [], ['plain']);

        expect($app_instance->fresh()->settings['override'])->toBe(['custom' => 'two', 'chart' => ['name' => 'release']]);
    });

    it('does both together, and a name in both is pinned', function () {
        $app_instance = Fixtures::instance([], ['override' => ['plain' => 'one', 'custom' => 'two']]);

        InstanceSettingsForm::apply($app_instance, ['plain' => 'three'], ['custom', 'plain']);

        expect($app_instance->fresh()->settings['override'])->toBe(['plain' => 'three']);
    });

    it('stores a password encrypted, and does not change one that is left blank', function () {
        $app_instance = Fixtures::instance([], [], ['key' => ['name' => 'key', 'type' => 'password']]);

        InstanceSettingsForm::apply($app_instance, ['key' => 'hunter2'], []);
        $stored = storedPin($app_instance, 'key');
        InstanceSettingsForm::apply($app_instance, ['key' => ''], []);

        expect(Crypt::decryptString($stored))->toBe('hunter2')
            ->and(storedPin($app_instance, 'key'))->toBe($stored);
    });

    it('refuses a name nothing declares, and writes nothing', function () {
        $app_instance = Fixtures::instance();

        expect(fn () => InstanceSettingsForm::apply($app_instance, ['plain' => 'pinned', 'nope' => 'x'], []))->toThrow(ValidationException::class)
            ->and(storedPin($app_instance, 'plain'))->toBeNull();
    });

    it('refuses to reset a name nothing declares', function () {
        $app_instance = Fixtures::instance([], ['override' => ['nope' => 'x']]);

        expect(fn () => InstanceSettingsForm::apply($app_instance, [], ['nope']))->toThrow(ValidationException::class)
            ->and(storedPin($app_instance, 'nope'))->toBe('x');
    });

    // The rule changes in the slice that has an override apply to a persistent configuration
    it('refuses a pin that would not be read', function () {
        $app_instance = Fixtures::instance(['fixed' => 'plan-fixed']);

        try {
            InstanceSettingsForm::apply($app_instance, ['fixed' => 'pinned'], []);
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe(['pins.fixed' => [__('admin.instance_settings.not_pinnable')]])
                ->and(storedPin($app_instance, 'fixed'))->toBeNull();

            return;
        }

        $this->fail('The pin was accepted');
    });

    it('can take off a pin that is held and not read', function () {
        $app_instance = Fixtures::instance([], ['override' => ['fixed' => 'ignored']]);

        InstanceSettingsForm::apply($app_instance, [], ['fixed']);

        expect(storedPin($app_instance, 'fixed'))->toBeNull();
    });

    it('writes into what is stored, not what the model was loaded with', function () {
        $app_instance = Fixtures::instance();
        $stale = AppInstance::find($app_instance->id);

        $app_instance->updateSetting('availability.since', '2026-01-01');
        InstanceSettingsForm::apply($stale, ['plain' => 'pinned'], []);

        expect($app_instance->fresh()->settings)->toEqual(['availability' => ['since' => '2026-01-01'], 'override' => ['plain' => 'pinned']]);
    });
});
