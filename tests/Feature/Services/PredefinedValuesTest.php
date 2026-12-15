<?php

use App\AppInstance;
use App\OrgSubdomain;
use App\Support\InstanceSettings\PredefinedValues;
use App\Support\InstanceSettings\SettingValue;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * Predefined values (docs/predefined-setting-values-plan.md, Slice 1): a plan writes `{url}`, and each app on it reads
 * its own address. `plain` is the demo profile's non-persistent setting and `fixed` its persistent one.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function resolved(AppInstance $app_instance, string $name): SettingValue
{
    return SettingValue::for($app_instance->fresh(), $name);
}

describe('the text', function () {
    it('fills in a token with what the instance has', function () {
        $app_instance = Fixtures::instance();

        expect(PredefinedValues::resolve('{url}/wp', $app_instance))->toBe($app_instance->address().'/wp')
            ->and(PredefinedValues::resolve('{domain}', $app_instance))->toBe($app_instance->domain())
            ->and(PredefinedValues::resolve('{instance_name}.{organization_slug}', $app_instance))->toBe($app_instance->name.'.'.$app_instance->organization->slug)
            ->and(PredefinedValues::resolve('{scheme}', $app_instance))->toBeIn(['http', 'https'])
            ->and(PredefinedValues::resolve('{subdomain}', $app_instance))->toBe(explode('.', $app_instance->domain())[0]);
    });

    it('follows the app\'s domain when it has one of its own', function () {
        $app_instance = Fixtures::instance();
        $domain = OrgSubdomain::factory()->create(['organization_id' => $app_instance->organization_id, 'name' => 'church.example.com']);
        $app_instance->primary_domain()->associate($domain);
        $app_instance->save();

        expect(PredefinedValues::resolve('{domain}', $app_instance->fresh()))->toBe('church.example.com');
    });

    it('leaves braces that are not a token as they are', function () {
        $app_instance = Fixtures::instance();
        $text = '{"a": {"b": 1}} {name} {{ .Values.x }} {{foo}} {Url} {}';

        expect(PredefinedValues::resolve($text, $app_instance))->toBe($text);
    });

    it('writes the text of a token with double braces', function () {
        expect(PredefinedValues::resolve('{{url}} is {url}', Fixtures::instance()))->toStartWith('{url} is ');
    });

    it('is empty for a token with nothing to give', function () {
        // The demo app has no parent
        expect(PredefinedValues::resolve('[{parent_url}]', Fixtures::instance()))->toBe('[]');
    });

    it('does not touch what is not text', function () {
        $app_instance = Fixtures::instance();

        expect(PredefinedValues::resolve(5, $app_instance))->toBe(5)
            ->and(PredefinedValues::resolve(null, $app_instance))->toBeNull()
            ->and(PredefinedValues::resolve(['{url}'], $app_instance))->toBe(['{url}']);
    });

    it('fills in only the tokens a setting allows', function () {
        $app_instance = Fixtures::instance();

        expect(PredefinedValues::resolve('{domain} {url}', $app_instance, ['domain']))->toBe($app_instance->domain().' {url}');
    });

    it('has an example for each token, and a label and description in each language', function () {
        foreach (['en', 'es'] as $locale) {
            app()->setLocale($locale);

            foreach (PredefinedValues::all() as $token) {
                expect($token['label'])->not->toStartWith('admin.')
                    ->and($token['description'])->not->toStartWith('admin.')
                    ->and($token['example'])->not->toBe('')
                    ->and(PredefinedValues::example('{'.$token['token'].'}'))->toBe($token['example']);
            }
        }
    });

    it('may be limited to a few tokens', function () {
        expect(array_column(PredefinedValues::all(['url', 'domain']), 'token'))->toBe(['url', 'domain']);
    });

    it('is for text, unless the setting turns it off', function () {
        expect(PredefinedValues::allowedFor(['type' => 'string']))->toBeTrue()
            ->and(PredefinedValues::allowedFor(['type' => 'textarea']))->toBeTrue()
            ->and(PredefinedValues::allowedFor([]))->toBeTrue()
            ->and(PredefinedValues::allowedFor(['type' => 'int']))->toBeFalse()
            ->and(PredefinedValues::allowedFor(['type' => 'password']))->toBeFalse()
            ->and(PredefinedValues::allowedFor(['type' => 'string', 'predefined' => false]))->toBeFalse()
            ->and(PredefinedValues::onlyFor(['predefined' => ['url']]))->toBe(['url'])
            ->and(PredefinedValues::onlyFor(['predefined' => true]))->toBeNull();
    });
});

describe('what a setting is for an app', function () {
    it('is the plan\'s text with the app\'s own values, and keeps the text as stored', function () {
        $app_instance = Fixtures::instance(['plain' => '{url}/site']);
        $setting = resolved($app_instance, 'plain');

        expect($setting->value)->toBe($app_instance->address().'/site')
            ->and($setting->raw)->toBe('{url}/site')
            ->and($setting->layers[SettingValue::PLAN])->toBe(['value' => '{url}/site'])
            ->and($setting->source)->toBe(SettingValue::PLAN);
    });

    it('is different for each app on the plan', function () {
        $first = Fixtures::instance(['plain' => '{instance_name}']);
        $second = Fixtures::instance(['plain' => '{instance_name}']);

        expect(resolved($first, 'plain')->value)->toBe($first->name)
            ->and(resolved($second, 'plain')->value)->toBe($second->name)
            ->and($first->name)->not->toBe($second->name);
    });

    it('is what the instance copied of a persistent setting, filled in when it is read', function () {
        $app_instance = Fixtures::instance(['fixed' => '{url}'], ['configurations' => ['fixed' => '{url}']]);
        $setting = resolved($app_instance, 'fixed');

        expect($setting->source)->toBe(SettingValue::INSTANCE)
            ->and($setting->value)->toBe($app_instance->address())
            ->and($setting->raw)->toBe('{url}');
    });

    it('is exactly what the admin pinned, and what the customer chose', function () {
        $pinned = Fixtures::instance(['plain' => '{url}'], ['override' => ['plain' => '{url}']]);
        $chosen = Fixtures::instance(['custom' => '{url}'], ['configurations' => ['custom' => '{url}']]);

        expect(resolved($pinned, 'plain')->value)->toBe('{url}')
            ->and(resolved($chosen, 'custom')->value)->toBe('{url}');
    });

    it('is filled in for a setting the plan adds', function () {
        $app_instance = Fixtures::instance(['extra' => '{domain}'], [], ['extra' => ['name' => 'extra', 'type' => 'string']]);

        expect(resolved($app_instance, 'extra')->value)->toBe($app_instance->domain());
    });

    it('is not filled in for a setting that turns it off, or is not text', function () {
        $app_instance = Fixtures::instance(['off' => '{url}', 'number' => '{url}'], [], [
            'off' => ['name' => 'off', 'type' => 'string', 'predefined' => false],
            'number' => ['name' => 'number', 'type' => 'int'],
        ]);

        expect(resolved($app_instance, 'off')->value)->toBe('{url}')
            ->and(resolved($app_instance, 'number')->value)->toBe('{url}');
    });

    it('is shown filled in beneath a pin', function () {
        $app_instance = Fixtures::instance(['plain' => '{domain}'], ['override' => ['plain' => 'pinned']]);

        expect(resolved($app_instance, 'plain')->beneath())->toBe(['source' => SettingValue::PLAN, 'value' => $app_instance->domain()]);
    });
});
