<?php

use App\AppInstance;
use App\Support\InstanceSettings\InstanceSettingsForm;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the admin's page only shows of the settings (docs/instance-settings-plan.md, Slice 3 and 7): what the system
 * keeps, the pins on names nothing declares, and the whole of it with the secrets taken out.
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
