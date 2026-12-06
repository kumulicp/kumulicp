<?php

use App\Support\InstanceSettings\InstanceSettings;
use App\Support\InstanceSettings\UndeclaredSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * InstanceSettings: every key an app instance's settings may hold, and every configuration, and whose they are
 * (docs/instance-settings-plan.md, Slice 1). And the guard that says when a key nothing declares is written.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

describe('the keys', function () {
    it('are the core\'s, with what kind each is and who may write it', function () {
        $settings = InstanceSettings::for(Fixtures::instance());

        expect($settings->get('configurations'))->toMatchArray(['kind' => InstanceSettings::VALUE, 'owners' => ['admin', 'customer'], 'source' => 'core'])
            ->and($settings->get('override'))->toMatchArray(['kind' => InstanceSettings::VALUE, 'owners' => ['admin']])
            ->and($settings->get('features')['kind'])->toBe(InstanceSettings::FEATURE)
            ->and($settings->get('volumes')['kind'])->toBe(InstanceSettings::VOLUME)
            ->and($settings->get('self_registration_enabled')['owners'])->toBe(['customer'])
            ->and($settings->get('sso_client_secret'))->toMatchArray(['kind' => InstanceSettings::SYSTEM, 'owners' => ['system']])
            ->and($settings->get('availability')['kind'])->toBe(InstanceSettings::SYSTEM);
    });

    it('say which are going away with the volume stack', function () {
        $settings = InstanceSettings::for(Fixtures::instance());

        expect($settings->get('chart_storage')['legacy'])->toBeTrue()
            ->and($settings->get('existing_claim')['legacy'])->toBeTrue()
            // Where the overrides that were not read are set aside
            ->and($settings->get('legacy'))->toMatchArray(['kind' => InstanceSettings::SYSTEM, 'owners' => ['system'], 'legacy' => true])
            ->and($settings->get('volumes')['legacy'])->toBeFalse();
    });

    it('include what the app\'s own profile declares', function () {
        $settings = InstanceSettings::for(Fixtures::instance());

        expect($settings->has('plugin_state'))->toBeTrue()
            ->and($settings->get('plugin_state'))->toBe(['kind' => 'system', 'owners' => ['system'], 'aspect' => null, 'source' => 'profile', 'legacy' => false])
            ->and($settings->get('plugin_choice'))->toMatchArray(['kind' => 'value', 'owners' => ['admin'], 'aspect' => 'settings']);
    });

    it('do not include what nothing declares', function () {
        $settings = InstanceSettings::for(Fixtures::instance());

        expect($settings->has('mystery'))->toBeFalse()
            ->and($settings->get('mystery'))->toBeNull()
            ->and($settings->keys())->toContain('configurations', 'plugin_state')->not->toContain('mystery');
    });

    it('say what an owner may write', function () {
        $settings = InstanceSettings::for(Fixtures::instance());

        expect($settings->ownedBy(InstanceSettings::ADMIN))->toContain('configurations', 'override', 'features', 'volumes', 'plugin_choice')
            ->not->toContain('sso', 'self_registration_enabled', 'plugin_state')
            ->and($settings->ownedBy(InstanceSettings::CUSTOMER))->toBe(['configurations', 'features', 'self_registration_enabled'])
            ->and($settings->ownedBy(InstanceSettings::SYSTEM))->toContain('sso', 'plugin_state')->not->toContain('configurations');
    });

    it('know the core\'s without a profile to ask', function () {
        expect(InstanceSettings::isCore('override'))->toBeTrue()
            ->and(InstanceSettings::isCore('plugin_state'))->toBeFalse();
    });
});

describe('what a profile declares', function () {
    it('is checked', function (array $declared, string $message) {
        expect(fn () => InstanceSettings::normalize($declared))->toThrow(InvalidArgumentException::class, $message);
    })->with([
        'a name with a dot' => [['a.b' => ['owner' => 'system']], 'lowercase letters'],
        'a name in capitals' => [['Plugin' => ['owner' => 'system']], 'lowercase letters'],
        'a key of the core\'s' => [['features' => ['owner' => 'system']], 'the core\'s'],
        'no owner' => [['plugin_state' => []], 'needs an owner'],
        'an owner that is none' => [['plugin_state' => ['owner' => 'nobody']], 'needs an owner'],
        'a part that is none' => [['plugin_state' => ['owner' => 'system', 'colour' => 'red']], 'has no colour'],
    ]);

    it('is nothing when the profile declares nothing', function () {
        expect(InstanceSettings::normalize([]))->toBe([]);
    });
});

describe('the configurations', function () {
    it('are the profile\'s, with the flags it gives them', function () {
        $settings = InstanceSettings::for(Fixtures::instance());

        expect($settings->configuration('plain'))->toMatchArray(['persistent' => false, 'personalized' => false, 'owners' => ['admin'], 'added' => false])
            ->and($settings->configuration('fixed'))->toMatchArray(['persistent' => true, 'personalized' => false])
            ->and($settings->configuration('custom'))->toMatchArray(['persistent' => false, 'personalized' => true, 'owners' => ['admin', 'customer']])
            ->and($settings->configuration('plain')['definition']['default'])->toBe('default-plain');
    });

    it('include the ones the plan adds, which are persistent when it says so and never personalized', function () {
        $settings = InstanceSettings::for(Fixtures::instance([], [], [
            'extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => true, 'personalized' => true, 'aspect' => 'settings'],
        ]));

        expect($settings->configuration('extra'))->toMatchArray([
            'persistent' => true,
            'personalized' => false,
            'owners' => ['admin'],
            'aspect' => 'settings',
            'added' => true,
        ]);
    });

    it('are nothing for a name no profile or plan declares', function () {
        expect(InstanceSettings::for(Fixtures::instance())->configuration('nope'))->toBeNull();
    });
});

describe('writing a setting that nothing declares', function () {
    it('says nothing for a key of the core\'s, or one the profile declares', function () {
        $app_instance = Fixtures::instance();
        Log::spy();

        $app_instance->updateSetting('availability.since', '2026-01-01');
        $app_instance->updateSetting('plugin_state.done', true);

        Log::shouldNotHaveReceived('warning');
    });

    it('says so, and writes it all the same', function () {
        $app_instance = Fixtures::instance();
        Log::spy();

        $app_instance->updateSetting('mystery.inner', 1);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => str_contains($message, "'mystery'") && $context['key'] === 'mystery')->once();
        expect($app_instance->fresh()->setting('mystery.inner'))->toBe(1);
    });

    it('says so once for a key, and again for another', function () {
        $app_instance = Fixtures::instance();
        Log::spy();

        $app_instance->updateSetting('mystery', 1);
        $app_instance->updateSetting('mystery', 2);
        $app_instance->updateSetting('puzzle', 1);

        Log::shouldHaveReceived('warning')->times(2);
    });

    it('says so again an hour later', function () {
        $app_instance = Fixtures::instance();
        Log::spy();

        $app_instance->updateSetting('mystery', 1);
        Cache::forget("instance-settings.undeclared.{$app_instance->application_id}.mystery");
        $app_instance->updateSetting('mystery', 2);

        Log::shouldHaveReceived('warning')->times(2);
    });
});

describe('writing a setting that nothing declares, where it is refused', function () {
    beforeEach(fn () => config(['instance_settings.strict' => true]));

    it('refuses it, and writes nothing', function () {
        $app_instance = Fixtures::instance();

        expect(fn () => $app_instance->updateSetting('mystery.inner', 1))->toThrow(UndeclaredSetting::class, "'mystery'")
            ->and($app_instance->fresh()->setting('mystery'))->toBeNull();
    });

    it('refuses the whole of a write that holds one', function () {
        $app_instance = Fixtures::instance();

        expect(fn () => $app_instance->updateSettings(['availability.since' => '2026-01-01', 'mystery' => 1]))->toThrow(UndeclaredSetting::class)
            ->and($app_instance->fresh()->setting('availability.since'))->toBeNull();
    });

    it('takes a key of the core\'s, and one the profile declares', function () {
        $app_instance = Fixtures::instance();

        $app_instance->updateSetting('availability.since', '2026-01-01');
        $app_instance->updateSetting('plugin_state.done', true);

        expect($app_instance->fresh()->setting('plugin_state.done'))->toBeTrue();
    });
});
