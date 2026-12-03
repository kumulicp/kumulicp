<?php

use App\AppInstance;
use App\Updates\Aspects\ReleaseAspect;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * Which layer a configuration is read from: the admin's override, the instance's own value, the plan's, the
 * profile's default.
 *
 * Pins the CURRENT behaviour of AppInstanceService::configuration() before it is rebuilt on one resolver
 * (docs/instance-settings-plan.md, Slice 0), quirks included. Where the plan changes a rule on purpose, the
 * test says so, and is changed in the slice that changes it.
 *
 * The app is of the kind a plugin brings (PrecedenceDemoProfile): `plain`, `fixed` (persistent), `custom`
 * (personalized) and `fixed-custom` (both).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// The plan's value of a configuration, changed after the instance was made
function changePlan(AppInstance $app_instance, array $configurations): void
{
    $plan = $app_instance->plan;
    $plan->updateSettings(['configurations' => array_merge((array) $plan->setting('configurations'), $configurations)]);
    $plan->save();
}

describe('a configuration that is neither persistent nor personalized', function () {
    it('is the default, until the plan says otherwise', function () {
        $app_instance = Fixtures::instance();

        expect(Fixtures::value($app_instance, 'plain'))->toBe('default-plain');

        changePlan($app_instance, ['plain' => 'plan-plain']);

        expect(Fixtures::value($app_instance, 'plain'))->toBe('plan-plain');
    });

    it('is the admin\'s override when there is one', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned']]);

        expect(Fixtures::value($app_instance, 'plain'))->toBe('pinned');
    });

    it('keeps an override that equals the plan\'s value, when the plan changes', function () {
        $app_instance = Fixtures::instance(['plain' => 'same'], ['override' => ['plain' => 'same']]);

        changePlan($app_instance, ['plain' => 'changed']);

        expect(Fixtures::value($app_instance, 'plain'))->toBe('same');
    });

    it('follows the plan when the instance has no override', function () {
        $app_instance = Fixtures::instance(['plain' => 'first']);

        changePlan($app_instance, ['plain' => 'second']);

        expect(Fixtures::value($app_instance, 'plain'))->toBe('second');
    });

    it('ignores a value the instance holds in `configurations`: that layer is only read for persistent and personalized ones', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['configurations' => ['plain' => 'dead']]);

        expect(Fixtures::value($app_instance, 'plain'))->toBe('plan-plain');
    });

    it('is nothing, not the plan\'s value, when the override is there and null: a null is a value', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => null]]);

        expect(Fixtures::value($app_instance, 'plain'))->toBeNull();
    });
});

describe('a persistent configuration', function () {
    it('is what the instance holds, whatever the plan says now', function () {
        $app_instance = Fixtures::instance(['fixed' => 'plan-fixed'], ['configurations' => ['fixed' => 'copied-at-activation']]);

        expect(Fixtures::value($app_instance, 'fixed'))->toBe('copied-at-activation');

        changePlan($app_instance, ['fixed' => 'changed']);

        expect(Fixtures::value($app_instance, 'fixed'))->toBe('copied-at-activation');
    });

    it('is the plan\'s when the instance holds none', function () {
        $app_instance = Fixtures::instance(['fixed' => 'plan-fixed']);

        expect(Fixtures::value($app_instance, 'fixed'))->toBe('plan-fixed');
    });

    // The rule the plan changes: an override applies to every configuration (docs/instance-settings-plan.md, "The model")
    it('ignores the admin\'s override, which is only read for a configuration that is not persistent', function () {
        $app_instance = Fixtures::instance(
            ['fixed' => 'plan-fixed'],
            ['configurations' => ['fixed' => 'copied-at-activation'], 'override' => ['fixed' => 'pinned']],
        );

        expect(Fixtures::value($app_instance, 'fixed'))->toBe('copied-at-activation');

        $without_copy = Fixtures::instance(['fixed' => 'plan-fixed'], ['override' => ['fixed' => 'pinned']]);

        expect(Fixtures::value($without_copy, 'fixed'))->toBe('plan-fixed');
    });
});

describe('a personalized configuration, which the customer may change', function () {
    it('is the customer\'s value, over the plan\'s', function () {
        $app_instance = Fixtures::instance(['custom' => 'plan-custom'], ['configurations' => ['custom' => 'customer-custom']]);

        expect(Fixtures::value($app_instance, 'custom'))->toBe('customer-custom');
    });

    it('is the admin\'s override over the customer\'s value', function () {
        $app_instance = Fixtures::instance(
            ['custom' => 'plan-custom'],
            ['configurations' => ['custom' => 'customer-custom'], 'override' => ['custom' => 'pinned']],
        );

        expect(Fixtures::value($app_instance, 'custom'))->toBe('pinned');
    });

    it('is the plan\'s, and then the default, when neither the admin nor the customer chose', function () {
        $app_instance = Fixtures::instance(['custom' => 'plan-custom']);

        expect(Fixtures::value($app_instance, 'custom'))->toBe('plan-custom')
            ->and(Fixtures::value(Fixtures::instance(), 'custom'))->toBe('default-custom');
    });
});

describe('a configuration that is persistent and personalized', function () {
    it('is the instance\'s own value, and the admin\'s override is ignored, as for any persistent one', function () {
        $app_instance = Fixtures::instance(
            ['fixed-custom' => 'plan-value'],
            ['configurations' => ['fixed-custom' => 'own'], 'override' => ['fixed-custom' => 'pinned']],
        );

        expect(Fixtures::value($app_instance, 'fixed-custom'))->toBe('own');
    });
});

describe('a configuration the plan adds to the profile\'s', function () {
    it('is persistent when the plan says so', function () {
        $app_instance = Fixtures::instance(
            ['extra' => 'plan-extra'],
            ['configurations' => ['extra' => 'own'], 'override' => ['extra' => 'pinned']],
            ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => true]],
        );

        expect(Fixtures::value($app_instance, 'extra'))->toBe('own');
    });

    it('takes the admin\'s override when it is not persistent', function () {
        $app_instance = Fixtures::instance(
            ['extra' => 'plan-extra'],
            ['override' => ['extra' => 'pinned']],
            ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => false]],
        );

        expect(Fixtures::value($app_instance, 'extra'))->toBe('pinned');
    });

    // Only the profile's own flag is read: a plan can make one persistent, and not personalized
    it('is not personalized by the plan\'s saying so', function () {
        $app_instance = Fixtures::instance(
            ['extra' => 'plan-extra'],
            ['configurations' => ['extra' => 'customer']],
            ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => false, 'personalized' => true]],
        );

        expect(Fixtures::value($app_instance, 'extra'))->toBe('plan-extra');
    });
});

// The aspects fingerprint what an instance holds by the key, not by whether anything reads it
describe('the release fingerprint', function () {
    it('changes with a value the instance holds that nothing reads', function (array $settings) {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain', 'fixed' => 'plan-fixed']);
        $before = (new ReleaseAspect)->fingerprint($app_instance);

        $app_instance->settings = $settings;
        $app_instance->save();

        expect((new ReleaseAspect)->fingerprint($app_instance->fresh()))->not->toBe($before);
    })->with([
        'a `configurations` value of one that is not persistent' => [['configurations' => ['plain' => 'dead']]],
        'an override of a persistent one' => [['override' => ['fixed' => 'ignored']]],
    ]);

    it('changes with an override that applies', function () {
        $app_instance = Fixtures::instance(['plain' => 'plan-plain']);
        $before = (new ReleaseAspect)->fingerprint($app_instance);

        $app_instance->settings = ['override' => ['plain' => 'pinned']];
        $app_instance->save();

        expect((new ReleaseAspect)->fingerprint($app_instance->fresh()))->not->toBe($before);
    });

    it('does not change with a key that is none of the configurations\' layers', function () {
        $app_instance = Fixtures::instance();
        $before = (new ReleaseAspect)->fingerprint($app_instance);

        $app_instance->settings = ['availability' => ['since' => '2026-01-01'], 'maintenance' => ['enabled' => true]];
        $app_instance->save();

        expect((new ReleaseAspect)->fingerprint($app_instance->fresh()))->toBe($before);
    });
});
