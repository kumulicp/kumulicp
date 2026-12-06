<?php

use App\AppInstance;
use App\Updates\Aspects\ReleaseAspect;
use App\Updates\Aspects\SettingsAspect;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the release and the settings of an app are fingerprinted with, of what the instance itself holds
 * (docs/instance-settings-plan.md, Slice 2): what is read, and not what only happens to be held, and not the release's
 * name.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// Both fingerprints of the instance as it is stored now
function fingerprintsOf(AppInstance $app_instance): array
{
    $app_instance = $app_instance->fresh();

    return [
        'release' => (new ReleaseAspect)->fingerprint($app_instance),
        'settings' => (new SettingsAspect)->fingerprint($app_instance),
    ];
}

function holding(AppInstance $app_instance, array $settings): AppInstance
{
    $app_instance->settings = $settings;
    $app_instance->save();

    return $app_instance;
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
