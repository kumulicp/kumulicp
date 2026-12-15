<?php

use App\Support\InstanceSettings\PlanSettingsForm;
use App\Support\InstanceSettings\PredefinedValues;
use Illuminate\Support\Facades\Validator;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * What the plan's form accepts of a value that holds predefined values (docs/predefined-setting-values-plan.md,
 * Slice 3): a typo of a token is refused with what it was probably meant to be, and the rules of the setting are
 * checked against the text with an example for each token.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// The errors of the plan's form for one value of `plain`, or of a setting the plan adds
function planFormErrors(string $value, string $name = 'plain', array $added = []): array
{
    $plan = Fixtures::instance()->plan;
    $configurations = [$name => $value];
    $rules = PlanSettingsForm::rules($plan, $configurations, $added);

    return Validator::make(['configurations' => $configurations], $rules)->errors()->get("configurations.{$name}");
}

function siteSetting(string $validations): array
{
    return ['site' => ['name' => 'site', 'type' => 'string', 'validations' => $validations]];
}

describe('a token written wrong', function () {
    it('is refused with the one it is close to', function () {
        expect(planFormErrors('https://{dmain}/wp'))->toBe(['{dmain} is not a predefined value. Did you mean {domain}?'])
            ->and(planFormErrors('{URL}'))->toBe(['{URL} is not a predefined value. Did you mean {url}?'])
            ->and(planFormErrors('{organisation_slug}'))->toBe(['{organisation_slug} is not a predefined value. Did you mean {organization_slug}?']);
    });

    it('is only found where there is a token it resembles', function () {
        expect(planFormErrors('{foo} {"a": {"b": 1}} {{ .Values.x }}'))->toBe([])
            ->and(PredefinedValues::mistake('{foo}'))->toBeNull();
    });

    it('is a token the setting does not allow', function () {
        expect(PredefinedValues::mistake('{url}', ['domain']))->toBe(['token' => 'url', 'suggestion' => null])
            ->and(PredefinedValues::mistake('{domain}', ['domain']))->toBeNull()
            ->and(PredefinedValues::mistake('{dmain}', ['domain']))->toBe(['token' => 'dmain', 'suggestion' => 'domain']);
    });

    it('is not one written with double braces', function () {
        expect(PredefinedValues::mistake('{{dmain}} {{url}}'))->toBeNull();
    });
});

describe('the rules of the setting', function () {
    it('are checked against the text with an example for each token', function () {
        expect(planFormErrors('https://{domain}/wp', 'site', siteSetting('url')))->toBe([])
            ->and(planFormErrors('{domain} wp', 'site', siteSetting('url')))->not->toBe([])
            ->and(planFormErrors('{organization_name}', 'site', siteSetting('max:5')))->not->toBe([]);
    });

    it('are the ones it had for a value with no token in it', function () {
        expect(planFormErrors('not a url', 'site', siteSetting('url')))->not->toBe([])
            ->and(planFormErrors('https://example.org', 'site', siteSetting('url')))->toBe([]);
    });

    it('allow an empty value, as the plan may keep one', function () {
        $plan = Fixtures::instance()->plan;
        $rules = PlanSettingsForm::rules($plan, ['plain' => null], []);

        expect(Validator::make(['configurations' => ['plain' => null]], $rules)->errors()->all())->toBe([]);
    });
});
