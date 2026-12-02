<?php

use App\AppInstance;
use App\Support\InstanceSettings\InstanceSettingsForm;
use Illuminate\Validation\ValidationException;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the admin's page may change of the settings as JSON, and what it only shows (docs/instance-settings-plan.md,
 * Slice 3): the keys the registry gives the admin, and not the system's, the customer's, the release's name, or a key
 * nothing declares.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// An instance that holds one of each kind of thing
function fullInstance(): AppInstance
{
    return Fixtures::instance(['plain' => 'plan-plain'], [
        'configurations' => ['fixed' => 'copied'],
        'override' => [
            'plain' => 'pinned',
            'username' => 'Administrator',
            'chart' => ['values' => ['fullNameOverride' => 'riverside-demo-1']],
            'pvc' => ['name' => 'claim'],
        ],
        'features' => ['a' => ['name' => 'a', 'status' => 'enabled']],
        'sso' => ['slug' => 'riverside'],
        'sso_client_id' => 'cipher-id',
        'sso_client_secret' => 'cipher-secret',
        'site_api_key' => 'cipher-key',
        'plugin_state' => ['done' => true],
        'plugin_choice' => ['on' => true],
        'mystery' => 1,
        'chart_storage' => 5,
        'self_registration_enabled' => true,
    ]);
}

describe('what the JSON holds', function () {
    it('is what the admin owns, without what the charts keep under override', function () {
        $editable = InstanceSettingsForm::editable(fullInstance());

        expect(array_keys($editable))->toBe(['configurations', 'override', 'features', 'plugin_choice'])
            ->and($editable['override'])->toBe(['plain' => 'pinned', 'username' => 'Administrator']);
    });

    it('is nothing when the instance has no settings', function () {
        $app_instance = Fixtures::instance();

        expect(InstanceSettingsForm::editable($app_instance))->toBe([]);
    });
});

describe('replacing it', function () {
    it('changes what the admin owns, and keeps all the rest as it is stored', function () {
        $app_instance = fullInstance();

        InstanceSettingsForm::replace($app_instance, ['override' => ['plain' => 'new'], 'plugin_choice' => ['on' => false]]);

        $settings = $app_instance->fresh()->settings;

        // The configurations and the features were not given: they are gone
        expect($settings)->not->toHaveKeys(['configurations', 'features'])
            ->and($settings['plugin_choice'])->toBe(['on' => false])
            ->and($settings['sso'])->toBe(['slug' => 'riverside'])
            ->and($settings['sso_client_secret'])->toBe('cipher-secret')
            ->and($settings['plugin_state'])->toBe(['done' => true])
            ->and($settings['mystery'])->toBe(1)
            ->and($settings['chart_storage'])->toBe(5)
            ->and($settings['self_registration_enabled'])->toBeTrue();
    });

    it('keeps the release\'s name and the claim a job found, and takes the override it is given for the rest', function () {
        $app_instance = fullInstance();

        // Whatever it says of them, as an old copy of the page would
        InstanceSettingsForm::replace($app_instance, ['override' => ['plain' => 'new', 'chart' => ['values' => ['fullNameOverride' => 'other']]]]);

        expect($app_instance->fresh()->settings['override'])->toBe([
            'plain' => 'new',
            'chart' => ['values' => ['fullNameOverride' => 'riverside-demo-1']],
            'pvc' => ['name' => 'claim'],
        ]);
    });

    it('refuses a key the admin does not own, and changes nothing', function (string $key) {
        $app_instance = fullInstance();
        $before = $app_instance->fresh()->settings;

        try {
            InstanceSettingsForm::replace($app_instance, ['override' => [], $key => 'x']);
        } catch (ValidationException $exception) {
            expect($exception->errors()['settings'][0])->toContain($key)
                ->and($app_instance->fresh()->settings)->toBe($before);

            return;
        }

        $this->fail("{$key} was accepted");
    })->with(['the system\'s' => ['sso'], 'the customer\'s' => ['self_registration_enabled'], 'a plugin\'s system key' => ['plugin_state'], 'one nothing declares' => ['mystery']]);

    it('writes into what is stored, not what the model was loaded with', function () {
        $app_instance = Fixtures::instance();
        $stale = AppInstance::find($app_instance->id);

        $app_instance->updateSetting('availability.since', '2026-01-01');
        InstanceSettingsForm::replace($stale, ['override' => ['plain' => 'pinned']]);

        expect($app_instance->fresh()->settings)->toEqual(['availability' => ['since' => '2026-01-01'], 'override' => ['plain' => 'pinned']]);
    });
});

describe('what the system keeps', function () {
    it('is every key the admin does not own, and what is kept under override, with the secrets masked', function () {
        $system = InstanceSettingsForm::system(fullInstance());

        expect(array_column($system['keys'], 'key'))->toBe([
            'sso', 'sso_client_id', 'sso_client_secret', 'site_api_key', 'plugin_state', 'mystery', 'chart_storage', 'self_registration_enabled', 'override.chart', 'override.pvc',
        ]);

        $keys = collect($system['keys'])->keyBy('key');

        expect($keys['sso']['value'])->toBe(['slug' => 'riverside'])
            ->and($keys['sso_client_id']['value'])->toBe(InstanceSettingsForm::MASK)
            ->and($keys['sso_client_secret']['value'])->toBe(InstanceSettingsForm::MASK)
            ->and($keys['site_api_key']['value'])->toBe(InstanceSettingsForm::MASK)
            ->and($keys['override.chart']['value'])->toBe(['values' => ['fullNameOverride' => 'riverside-demo-1']]);
    });

    it('says where each key is from, and which are going away', function () {
        $keys = collect(InstanceSettingsForm::system(fullInstance())['keys'])->keyBy('key');

        expect([$keys['sso']['source'], $keys['plugin_state']['source'], $keys['mystery']['source']])->toBe(['core', 'profile', 'unknown'])
            ->and($keys['chart_storage']['legacy'])->toBeTrue()
            ->and($keys['sso']['legacy'])->toBeFalse();
    });

    it('lists the pins on names nothing declares', function () {
        expect(InstanceSettingsForm::system(fullInstance())['undeclared_pins'])->toBe(['username' => 'Administrator']);
    });

    it('has nothing for an instance that keeps nothing', function () {
        expect(InstanceSettingsForm::system(Fixtures::instance()))->toBe(['keys' => [], 'undeclared_pins' => []]);
    });
});

describe('the whole of it', function () {
    it('has the secrets taken out, and the rest as it is', function () {
        $raw = InstanceSettingsForm::raw(fullInstance());

        expect($raw['sso_client_secret'])->toBe(InstanceSettingsForm::MASK)
            ->and($raw['sso_client_id'])->toBe(InstanceSettingsForm::MASK)
            ->and($raw['site_api_key'])->toBe(InstanceSettingsForm::MASK)
            ->and($raw['sso'])->toBe(['slug' => 'riverside'])
            ->and($raw['override']['plain'])->toBe('pinned')
            ->and(json_encode($raw))->not->toContain('cipher');
    });
});
