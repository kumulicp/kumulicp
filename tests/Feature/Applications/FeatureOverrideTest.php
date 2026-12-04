<?php

use App\AppInstance;
use App\Services\AppInstance\FeaturesService;
use App\Support\Facades\Application;
use App\Support\InstanceSettings\InstanceSettingsForm;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * An admin overrides the plan's for one feature of one app (docs/instance-settings-plan.md, "Features, and overriding
 * the plan's"): the app has it or not whatever the plan says and whatever the customer chose, a later change of the plan
 * does not reach it, and giving it back gives the customer their choice back.
 *
 * The demo app's three features, on a plan that says `enabled`, `optional` and `disabled` of them.
 */
beforeEach(function () {
    // The update an override asks for is queued, not run: the fixture app has no web server to run it on
    Queue::fake();
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// Always through the same model: the application keeps the service it first made for an instance
function featuresOf(AppInstance $app_instance): FeaturesService
{
    return Application::instance($app_instance)->features();
}

function storedFeature(AppInstance $app_instance, string $name): ?array
{
    return AppInstance::find($app_instance->id)->setting("features.{$name}");
}

describe('overriding', function () {
    it('turns on a feature the plan has off, and says what it was before', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        expect($features->isActive('disabled-feature'))->toBeFalse();

        $features->applyOverride('disabled-feature', 'enabled');

        expect($features->isActive('disabled-feature'))->toBeTrue()
            ->and(storedFeature($app_instance, 'disabled-feature'))->toBe([
                'name' => 'disabled-feature',
                'status' => 'enabled',
                'override' => true,
                'settings' => [],
                'previous' => ['status' => null],
            ]);
    });

    it('turns off a feature the plan has on', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        $features->applyOverride('enabled-feature', 'disabled');

        expect($features->isActive('enabled-feature'))->toBeFalse();
    });

    it('is not reached by a change of the plan, as the others are', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);
        $features->applyOverride('optional-feature', 'enabled');

        // The plan takes both away
        $app_instance->plan->updateSettings(['features.optional-feature.status' => 'disabled', 'features.enabled-feature.status' => 'disabled']);
        $features->rebuild();

        expect($features->isActive('optional-feature'))->toBeTrue()
            ->and($features->isActive('enabled-feature'))->toBeFalse();
    });

    it('says a feature changed when what the app has changed, and not when it did not', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        $features->applyOverride('enabled-feature', 'enabled');
        expect($features->updatedFeatures())->toHaveCount(0);

        $features->applyOverride('enabled-feature', 'disabled');
        expect($features->updatedFeatures())->toHaveCount(1);
    });

    it('refuses a feature the app does not have, a status that is none, and a setting the feature does not declare', function (string $name, string $status, array $settings) {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());

        expect(fn () => featuresOf($app_instance)->applyOverride($name, $status, $settings))->toThrow(InvalidArgumentException::class)
            ->and(storedFeature($app_instance, $name))->toBeNull();
    })->with([
        'a feature the app does not have' => ['nope', 'enabled', []],
        'a status that is none' => ['optional-feature', 'maybe', []],
        'a setting nothing declares' => ['optional-feature', 'enabled', ['colour' => 'red']],
    ]);
});

describe('giving it back', function () {
    it('gives the customer\'s choice back, where the plan lets them choose', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        $features->update(['optional-feature' => true]);
        $features->applyOverride('optional-feature', 'disabled');

        expect($features->isActive('optional-feature'))->toBeFalse()
            ->and(storedFeature($app_instance, 'optional-feature')['previous'])->toBe(['status' => 'enabled']);

        $features->removeOverride('optional-feature');

        expect($features->isActive('optional-feature'))->toBeTrue()
            ->and(storedFeature($app_instance, 'optional-feature'))->toBe(['name' => 'optional-feature', 'status' => 'enabled', 'override' => false]);
    });

    it('gives the plan\'s back where the plan decides', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        $features->applyOverride('enabled-feature', 'disabled');
        $features->removeOverride('enabled-feature');

        expect($features->isActive('enabled-feature'))->toBeTrue();
    });

    it('does nothing for a feature that is not overridden', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        $features->removeOverride('optional-feature');

        expect(storedFeature($app_instance, 'optional-feature'))->toBeNull()
            ->and($features->updatedFeatures())->toHaveCount(0);
    });

    it('keeps what the customer chose through a second override', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);

        $features->update(['optional-feature' => true]);
        $features->applyOverride('optional-feature', 'disabled');
        $features->applyOverride('optional-feature', 'enabled');

        expect(storedFeature($app_instance, 'optional-feature')['previous'])->toBe(['status' => 'enabled']);
    });
});

describe('the customer saving their choices', function () {
    it('leaves an override as it is, with what it holds, and does not count it as changed', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        $features = featuresOf($app_instance);
        $features->applyOverride('optional-feature', 'enabled');
        $changed = $features->updatedFeatures()->count();

        $features->update(['optional-feature' => false]);

        expect($features->isActive('optional-feature'))->toBeTrue()
            ->and($features->updatedFeatures())->toHaveCount($changed)
            ->and(storedFeature($app_instance, 'optional-feature'))->toBe([
                'name' => 'optional-feature',
                'status' => 'enabled',
                'override' => true,
                'settings' => [],
                'previous' => ['status' => null],
            ]);
    });

    it('is still the shape it was for the features that are not overridden', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());

        featuresOf($app_instance)->update(['optional-feature' => true]);

        expect(storedFeature($app_instance, 'optional-feature'))->toBe(['name' => 'optional-feature', 'status' => 'enabled', 'override' => false])
            ->and(storedFeature($app_instance, 'enabled-feature'))->toBe(['name' => 'enabled-feature', 'status' => 'enabled', 'override' => false]);
    });
});

it('reads an override that was written by hand with no settings', function () {
    $app_instance = Fixtures::instance([], ['features' => ['disabled-feature' => ['name' => 'disabled-feature', 'status' => 'enabled', 'override' => true]]], [], Fixtures::planFeatures());
    $features = featuresOf($app_instance);

    expect($features->isActive('disabled-feature'))->toBeTrue()
        ->and($features->all()['disabled-feature']['settings'])->toBe([]);
});

describe('what the page shows', function () {
    it('says what the plan says, what the app has, and what the customer chose', function () {
        $app_instance = Fixtures::instance([], [], [], Fixtures::planFeatures());
        featuresOf($app_instance)->update(['optional-feature' => true]);
        featuresOf($app_instance)->applyOverride('optional-feature', 'disabled');

        $page = collect(InstanceSettingsForm::features($app_instance))->keyBy('name');

        expect($page->keys()->all())->toBe(['enabled-feature', 'optional-feature', 'disabled-feature'])
            ->and($page['enabled-feature'])->toMatchArray(['plan_status' => 'enabled', 'status' => 'enabled', 'overridden' => false, 'previous' => null])
            ->and($page['optional-feature'])->toMatchArray(['plan_status' => 'optional', 'status' => 'disabled', 'overridden' => true, 'previous' => 'enabled', 'label' => 'Optional Feature'])
            ->and($page['disabled-feature'])->toMatchArray(['plan_status' => 'disabled', 'status' => 'disabled', 'overridden' => false]);
    });
});
