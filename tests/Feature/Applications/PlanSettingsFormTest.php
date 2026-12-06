<?php

use App\Support\InstanceSettings\PlanSettingsForm;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * The admin's form for the configurations of a plan (docs/app-plan-settings-plan.md, Slice 2): what a request is
 * validated with and what it writes, and which apps keep a value of their own. The page and the bulk editor through
 * it are in Plans/PlanConfigurationsSaveTest.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

describe('the values', function () {
    it('are the form\'s, as their type keeps them', function () {
        $plan = Fixtures::instance()->plan;

        $values = PlanSettingsForm::values($plan, ['plain' => 'new', 'custom-number' => '8', 'custom-flag' => '1'], []);

        expect($values)->toMatchArray(['plain' => 'new', 'custom-number' => 8, 'custom-flag' => true]);
    });

    it('keep what the plan holds for a name the form leaves out, and the default when it holds none', function () {
        $plan = Fixtures::instance(['plain' => 'chosen'])->plan;

        expect(PlanSettingsForm::values($plan, [], []))->toMatchArray(['plain' => 'chosen', 'fixed' => 'default-fixed', 'custom-number' => 5]);
    });

    it('keep a blank text blank, and make a blank number and switch a zero and an off', function () {
        $plan = Fixtures::instance()->plan;

        expect(PlanSettingsForm::values($plan, ['plain' => null, 'custom-number' => null, 'custom-flag' => null], []))
            ->toMatchArray(['plain' => null, 'custom-number' => 0, 'custom-flag' => false]);
    });

    it('encrypt a password once, and keep what the plan holds when it is blank', function () {
        $plan = Fixtures::instance(['custom-secret' => Crypt::encryptString('kept')])->plan;
        $stored = $plan->setting('configurations.custom-secret');

        $new = PlanSettingsForm::values($plan, ['custom-secret' => 'fresh'], [])['custom-secret'];

        expect(Crypt::decryptString($new))->toBe('fresh')
            ->and(PlanSettingsForm::values($plan, ['custom-secret' => $new], [])['custom-secret'])->toBe($new)
            ->and(PlanSettingsForm::values($plan, ['custom-secret' => null], [])['custom-secret'])->toBe($stored)
            ->and(PlanSettingsForm::values($plan, [], [])['custom-secret'])->toBe($stored);
    });

    it('include the settings the plan adds, and no others', function () {
        $plan = Fixtures::instance(['ghost' => 'nobody declares this'])->plan;
        $extra = ['name' => 'extra', 'type' => 'int', 'persistent' => false];

        $values = PlanSettingsForm::values($plan, ['extra' => '4', 'other' => 'x'], ['extra' => $extra]);

        expect($values)->toHaveKey('extra', 4)->not->toHaveKey('other')->not->toHaveKey('ghost');
    });
});

describe('the settings a plan adds', function () {
    it('are the ones the request has a value for, with the request\'s definition over the plan\'s', function () {
        $plan = Fixtures::instance([], [], ['old' => ['name' => 'old', 'type' => 'string'], 'kept' => ['name' => 'kept', 'type' => 'string']])->plan;

        $kept = PlanSettingsForm::additional($plan, ['kept' => 'x', 'new' => 'y'], ['kept' => ['name' => 'kept', 'type' => 'int'], 'new' => ['name' => 'new', 'type' => 'bool']]);

        expect(array_keys($kept))->toBe(['kept', 'new'])
            ->and($kept['kept']['type'])->toBe('int');
    });

    it('are only of the types a plan may add', function () {
        $plan = Fixtures::instance()->plan;

        $kept = PlanSettingsForm::additional($plan, ['a' => 1, 'b' => 1], ['a' => ['name' => 'a', 'type' => 'yaml'], 'b' => ['name' => 'b', 'type' => 'volume']]);

        expect(array_keys($kept))->toBe(['a']);
    });

    it('have the rules of their type, and allow a blank', function () {
        $plan = Fixtures::instance()->plan;

        $rules = PlanSettingsForm::rules($plan, ['extra' => '1'], ['extra' => ['name' => 'extra', 'type' => 'int']]);

        expect($rules['configurations.extra'])->toBe(['nullable', 'integer'])
            ->and($rules['configurations.plain'])->toBe(['nullable', 'string'])
            ->and(array_keys($rules))->toContain('configurations.fixed', 'configurations.custom-secret');
    });

    it('have their rules under the prefix of a plan in the bulk editor', function () {
        $plan = Fixtures::instance()->plan;

        expect(array_keys(PlanSettingsForm::rules($plan, [], [], "plans.{$plan->id}.")))->each->toStartWith("plans.{$plan->id}.configurations.");
    });
});

describe('applying', function () {
    it('writes the values and the settings the plan adds', function () {
        $plan = Fixtures::instance(['plain' => 'one'])->plan;
        $extra = ['name' => 'extra', 'type' => 'string', 'persistent' => false];

        PlanSettingsForm::apply($plan, ['plain' => 'two', 'extra' => 'x'], ['extra' => $extra]);

        $stored = $plan->fresh();

        expect($stored->setting('configurations'))->toMatchArray(['plain' => 'two', 'extra' => 'x'])
            ->and($stored->setting('additionalConfigs.extra'))->toBe($extra)
            ->and($plan->setting('configurations.plain'))->toBe('two');
    });

    it('does not erase what another request wrote since the plan was read', function () {
        $plan = Fixtures::instance(['plain' => 'one', 'fixed' => 'one'])->plan;

        // Another request changed `fixed` after this one read the plan
        $settings = $plan->settings;
        $settings['configurations']['fixed'] = 'other';
        DB::table('app_plans')->where('id', $plan->id)->update(['settings' => json_encode($settings)]);

        PlanSettingsForm::apply($plan, ['plain' => 'two'], []);

        expect($plan->fresh()->setting('configurations'))->toMatchArray(['plain' => 'two', 'fixed' => 'other']);
    });

    it('keeps the rest of the plan\'s settings as they are', function () {
        $plan = Fixtures::instance()->plan;
        $before = Arr::except($plan->settings, ['configurations', 'additionalConfigs']);

        PlanSettingsForm::apply($plan, ['plain' => 'two'], []);

        expect(Arr::except($plan->fresh()->settings, ['configurations', 'additionalConfigs']))->toBe($before);
    });
});

describe('the apps that keep a value of their own', function () {
    it('are counted for each name, with the apps on the plan', function () {
        $plan = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned'], 'configurations' => ['fixed' => 'copied', 'plain' => 'x']])->plan;

        expect(PlanSettingsForm::keeping($plan, ['plain', 'fixed', 'custom']))->toBe(['apps' => 1, 'own' => ['fixed' => 1, 'plain' => 1]]);
    });

    it('are listed for one name, with whether it is a pin or the instance\'s own', function () {
        $app_instance = Fixtures::instance([], ['override' => ['plain' => 'pinned'], 'configurations' => ['fixed' => 'copied']]);
        $plan = $app_instance->plan;

        expect(PlanSettingsForm::instances($plan, 'plain'))->toBe([['id' => $app_instance->id, 'organization_id' => $app_instance->organization_id, 'label' => (string) $app_instance->label, 'kind' => 'pin']])
            ->and(PlanSettingsForm::instances($plan, 'fixed')[0]['kind'])->toBe('instance')
            ->and(PlanSettingsForm::instances($plan, 'custom'))->toBe([]);
    });

    it('are none for a plan whose apps follow it', function () {
        $plan = Fixtures::instance(['plain' => 'plan-plain'])->plan;

        expect(PlanSettingsForm::keeping($plan, ['plain']))->toBe(['apps' => 1, 'own' => []]);
    });
});
