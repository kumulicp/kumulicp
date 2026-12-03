<?php

use App\AppInstance;
use App\Updates\Aspects\ReleaseAspect;
use App\Updates\Aspects\SettingsAspect;
use App\UpdateState;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the release and the settings of an app are fingerprinted with, of what the instance itself holds
 * (docs/instance-settings-plan.md, Slice 2): what is read, and not what only happens to be held, and not the release's
 * name. And the migration that stamps what was current with the new one.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// Both fingerprints of the instance as it is stored now
function fingerprintsOf(AppInstance $app_instance, bool $live = true): array
{
    $app_instance = $app_instance->fresh();

    return [
        'release' => (new ReleaseAspect)->fingerprint($app_instance, live_settings: $live),
        'settings' => (new SettingsAspect)->fingerprint($app_instance, live_settings: $live),
    ];
}

function holding(AppInstance $app_instance, array $settings): AppInstance
{
    $app_instance->settings = $settings;
    $app_instance->save();

    return $app_instance;
}

function restamp(): void
{
    (require base_path('database/migrations/2026_12_04_000100_restamp_fingerprints_for_live_settings.php'))->up();
}

function setAsideFirst(): void
{
    (require base_path('database/migrations/2026_12_04_000000_set_aside_overrides_that_were_not_read.php'))->up();
}

// The aspects as stamped by the code that stamped them before: what they were worked out as then
function stamped(AppInstance $app_instance, ?string $fingerprint = null): void
{
    foreach ([new ReleaseAspect, new SettingsAspect] as $aspect) {
        UpdateState::updateOrCreate(
            ['app_instance_id' => $app_instance->id, 'aspect' => $aspect->key()],
            ['fingerprint' => $fingerprint ?? $aspect->fingerprint($app_instance->fresh(), live_settings: false), 'applied_at' => now()],
        );
    }
}

function stateOf(AppInstance $app_instance, string $aspect): UpdateState
{
    return UpdateState::where('app_instance_id', $app_instance->id)->where('aspect', $aspect)->firstOrFail();
}

describe('the fingerprints', function () {
    it('do not change with what the instance holds that nothing reads, or what is only for the charts', function (array $settings) {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain', 'fixed' => 'plan-fixed']);
        $before = fingerprintsOf($app_instance);

        holding($app_instance, $settings);

        expect(fingerprintsOf($app_instance))->toBe($before);
    })->with([
        'a value of a configuration that is neither persistent nor personalized' => [['configurations' => ['plain' => 'dead']]],
        'the release\'s name' => [['override' => ['chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']]]]],
        'the claim a job found' => [['override' => ['pvc' => ['name' => 'claim']]]],
        'what was set aside' => [['legacy' => ['ignored_overrides' => ['fixed' => 'typed long ago']]]],
        'a key of the system\'s' => [['availability' => ['since' => '2026-01-01']]],
    ]);

    it('change with what the instance holds that is read', function (array $settings) {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain', 'fixed' => 'plan-fixed']);
        $before = fingerprintsOf($app_instance);

        holding($app_instance, $settings);

        expect(fingerprintsOf($app_instance)['release'])->not->toBe($before['release'])
            ->and(fingerprintsOf($app_instance)['settings'])->toBe($before['settings']);
    })->with([
        'a value of a persistent configuration' => [['configurations' => ['fixed' => 'copied']]],
        'a value of a personalized one, which the customer chose' => [['configurations' => ['custom' => 'customer']]],
        'an override' => [['override' => ['plain' => 'pinned']]],
        'an override of a persistent configuration' => [['override' => ['fixed' => 'pinned']]],
        'a value of a name nothing declares, which something may read' => [['configurations' => ['ghost' => 'x']]],
        'an override of a name nothing declares' => [['override' => ['username' => 'Administrator']]],
    ]);

    it('are of the aspect the configuration belongs to', function () {
        $app_instance = Fixtures::instance([], [], ['tune' => ['name' => 'tune', 'type' => 'string', 'aspect' => 'settings']]);
        $before = fingerprintsOf($app_instance);

        holding($app_instance, ['override' => ['tune' => 'pinned']]);

        expect(fingerprintsOf($app_instance)['settings'])->not->toBe($before['settings'])
            ->and(fingerprintsOf($app_instance)['release'])->toBe($before['release']);
    });
});

describe('the fingerprints as they were', function () {
    it('counted what nothing reads, and the release\'s name', function (array $settings) {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain']);
        $before = fingerprintsOf($app_instance, live: false);

        holding($app_instance, $settings);

        expect(fingerprintsOf($app_instance, live: false)['release'])->not->toBe($before['release']);
    })->with([
        'a value of a configuration that is neither persistent nor personalized' => [['configurations' => ['plain' => 'dead']]],
        'the release\'s name' => [['override' => ['chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']]]]],
    ]);

    it('are the same after the overrides that were not read are set aside, which is how they are told from new ones', function () {
        $app_instance = Fixtures::instance([], ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'typed long ago', 'plain' => 'kept']]);
        $before = fingerprintsOf($app_instance, live: false);

        setAsideFirst();

        expect($app_instance->fresh()->setting('legacy.ignored_overrides.fixed'))->toBe('typed long ago')
            ->and(fingerprintsOf($app_instance, live: false))->toBe($before);
    });
});

describe('stamping what was current', function () {
    it('gives an app that was current the fingerprint it has now', function () {
        $app_instance = Fixtures::instance([], ['configurations' => ['plain' => 'dead'], 'override' => ['chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']]]]);
        stamped($app_instance);

        restamp();

        $now = fingerprintsOf($app_instance);

        expect(stateOf($app_instance, 'release')->fingerprint)->toBe($now['release'])
            ->and(stateOf($app_instance, 'release')->current_fingerprint)->toBe($now['release'])
            ->and(stateOf($app_instance, 'settings')->fingerprint)->toBe($now['settings']);
    });

    it('leaves an app that was out of date as it was', function () {
        $app_instance = Fixtures::instance([], ['override' => ['chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']]]]);
        stamped($app_instance, str_repeat('a', 64));

        restamp();

        expect(stateOf($app_instance, 'release')->fingerprint)->toBe(str_repeat('a', 64))
            ->and(stateOf($app_instance, 'settings')->fingerprint)->toBe(str_repeat('a', 64));
    });

    it('leaves an app with nothing to change as it was', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned']]);
        stamped($app_instance);
        $before = stateOf($app_instance, 'release')->fingerprint;

        restamp();

        expect(stateOf($app_instance, 'release')->fingerprint)->toBe($before)
            ->and($before)->toBe(fingerprintsOf($app_instance)['release']);
    });

    it('keeps an app that had overrides set aside as up to date, after they are', function () {
        $app_instance = Fixtures::instance([], ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'typed long ago']]);
        stamped($app_instance);

        setAsideFirst();
        restamp();

        $now = fingerprintsOf($app_instance);

        expect(stateOf($app_instance, 'release')->fingerprint)->toBe($now['release'])
            ->and(stateOf($app_instance, 'settings')->fingerprint)->toBe($now['settings']);
    });

    it('does nothing for an app that was never stamped', function () {
        Fixtures::instance([], ['override' => ['chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']]]]);
        UpdateState::query()->delete();

        restamp();

        expect(UpdateState::count())->toBe(0);
    });
});
