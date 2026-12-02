<?php

use App\AppInstance;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * AppInstance::updateSetting() sets one setting in what is stored, not in what the model was loaded with
 * (docs/instance-settings-plan.md, Slice 1): the settings are one column, and several things write it.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function storedSettings(AppInstance $app_instance): ?array
{
    return AppInstance::find($app_instance->id)->settings;
}

it('keeps what another writer stored since the model was loaded', function () {
    $app_instance = Fixtures::instance();
    // Loaded before the other writer wrote
    $stale = AppInstance::find($app_instance->id);

    $app_instance->updateSetting('availability.since', '2026-01-01');
    $stale->updateSetting('maintenance.enabled', true);

    expect(storedSettings($app_instance))->toEqual([
        'availability' => ['since' => '2026-01-01'],
        'maintenance' => ['enabled' => true],
    ]);
});

it('leaves the model with what is stored, the other writer\'s settings included', function () {
    $app_instance = Fixtures::instance();
    $stale = AppInstance::find($app_instance->id);

    $app_instance->updateSetting('availability.since', '2026-01-01');
    $stale->updateSetting('maintenance.enabled', true);

    expect($stale->setting('availability.since'))->toBe('2026-01-01')
        ->and($stale->setting('maintenance.enabled'))->toBeTrue();
});

it('sets a setting under a parent that is not there, and keeps a null that it is given', function () {
    $app_instance = Fixtures::instance();

    $app_instance->updateSetting('a.b.c', null);

    expect(Arr::has(storedSettings($app_instance), 'a.b.c'))->toBeTrue()
        ->and(storedSettings($app_instance)['a']['b']['c'])->toBeNull();
});

it('saves what else the model has changed, as it always did', function () {
    $app_instance = Fixtures::instance();
    $loaded = AppInstance::find($app_instance->id);

    $loaded->label = 'Renamed';
    $loaded->updateSetting('availability.since', '2026-01-01');

    expect(AppInstance::find($app_instance->id)->label)->toBe('Renamed');
});

describe('several settings at once', function () {
    it('are set and forgotten in one write', function () {
        $app_instance = Fixtures::instance([], ['override' => ['plain' => 'one', 'custom' => 'two'], 'availability' => ['since' => '2026-01-01']]);

        $app_instance->updateSettings(['override.fixed' => 'three', 'maintenance.enabled' => true], ['override.plain']);

        expect(storedSettings($app_instance))->toEqual([
            'override' => ['custom' => 'two', 'fixed' => 'three'],
            'availability' => ['since' => '2026-01-01'],
            'maintenance' => ['enabled' => true],
        ]);
    });

    it('keep what another writer stored since the model was loaded', function () {
        $app_instance = Fixtures::instance();
        $stale = AppInstance::find($app_instance->id);

        $app_instance->updateSetting('availability.since', '2026-01-01');
        $stale->updateSettings(['maintenance.enabled' => true], ['nothing.there']);

        expect(storedSettings($app_instance))->toEqual(['availability' => ['since' => '2026-01-01'], 'maintenance' => ['enabled' => true]]);
    });
});

describe('settings the model has changed and not saved', function () {
    it('are the caller\'s intent, and are what the setting is set in', function () {
        $app_instance = Fixtures::instance();
        $app_instance->updateSetting('availability.since', '2026-01-01');

        $app_instance->settings = null;
        $app_instance->updateSetting('configurations', ['a' => 1]);

        expect(storedSettings($app_instance))->toEqual(['configurations' => ['a' => 1]]);
    });

    it('make resetSettings() still drop what the instance held', function () {
        $app_instance = Fixtures::instance(
            ['fixed' => 'plan-fixed', 'fixed-custom' => 'plan-fixed-custom'],
            ['override' => ['plain' => 'pinned'], 'availability' => ['since' => '2026-01-01']],
        );

        Application::resetSettings($app_instance);

        // What it takes from the plan is the persistent configurations, and nothing else is left
        expect(storedSettings($app_instance))->toEqual([
            'configurations' => ['fixed' => 'plan-fixed', 'fixed-custom' => 'plan-fixed-custom'],
        ]);
    });
});
