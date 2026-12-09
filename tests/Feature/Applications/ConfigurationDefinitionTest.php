<?php

use App\Support\Facades\Application as ApplicationFacade;
use App\Support\InstanceSettings\ConfigurationDefinition;
use App\Support\InstanceSettings\CustomerSettings;
use App\Support\InstanceSettings\InstanceSettingsForm;
use App\Support\InstanceSettings\StandardSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Lang;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * One shape for the definition of a configuration, and what every app says of the names they share
 * (docs/app-plan-settings-plan.md, Slice 1).
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function formField(App\AppInstance $app_instance, string $name): array
{
    return collect(InstanceSettingsForm::groups($app_instance->fresh()))->flatMap(fn (array $group) => $group['items'])->keyBy('name')->all()[$name];
}

describe('a standard name', function () {
    it('is in the group every app puts it in', function (string $name, string $group) {
        expect(StandardSettings::group($name))->toBe($group);
    })->with([
        ['replicaCount', 'scaling'],
        ['updateStrategy-type', 'scaling'],
        ['hpa-maxPods', 'scaling'],
        ['cronjob-resources-limits-cpu', 'cronjob'],
        ['resources-requests-memory', 'resources'],
        ['ingress-annotation-cluster_issuer', 'ingress'],
        ['oidc-auto-provision', 'signin'],
        ['enable-sso', 'signin'],
        ['nextcloud-mail-smtp-host', 'mail'],
        ['startupProbe-enabled', 'probes'],
        ['customReadinessProbe-path', 'probes'],
        ['persistence-0-name', 'storage'],
        ['image-pullPolicy', 'image'],
        ['mariadb', 'services'],
        ['externalDatabase-enabled', 'services'],
        ['civicrm-mail-domain', 'mail'],
        ['mail-fromAddress', 'mail'],
        ['nextcloud-php-memory-limit', 'php'],
        ['preview-max-x', 'preview'],
    ]);

    it('has no group when it is one only this app has', function () {
        expect(StandardSettings::group('nextcloud-trusted-domains'))->toBeNull()
            ->and(StandardSettings::group('plain'))->toBeNull();
    });

    it('has a label and a description, and the other names have neither', function () {
        expect(StandardSettings::label('resources-limits-cpu'))->toBe('CPU limit')
            ->and(StandardSettings::description('resources-limits-cpu'))->not->toBeNull()
            ->and(StandardSettings::label('nextcloud-trusted-domains'))->toBeNull()
            ->and(StandardSettings::description('nextcloud-trusted-domains'))->toBeNull();
    });

    it('is named by what every app means by it when an app puts its own name in front', function () {
        expect(StandardSettings::label('nextcloud-mail-smtp-host'))->toBe(StandardSettings::label('mail-smtp-host'))
            ->and(StandardSettings::label('civicrm-mail-smtp-host'))->toBe('SMTP host')
            ->and(StandardSettings::label('nextcloud-php-upload-limit'))->toBe('PHP upload limit')
            ->and(StandardSettings::description('civicrm-mail-fromAddress'))->not->toBeNull();
    });

    it('has a label in both languages for the settings the apps share', function (string $name) {
        foreach (['en', 'es'] as $locale) {
            app()->setLocale($locale);

            expect(StandardSettings::label($name))->not->toBeNull("no {$locale} label for {$name}");
        }

        app()->setLocale('en');
    })->with(['oidc-scope', 'cronjob-image', 'startupProbe-enabled', 'preview-max-memory', 'php-memory-limit']);

    it('is in the groups the pages have a title for', function () {
        foreach (['scaling', 'cronjob', 'resources', 'ingress', 'signin', 'mail', 'probes', 'storage', 'image', 'services', 'php', 'preview'] as $group) {
            expect(Lang::has("admin.instance_settings.groups.{$group}"))->toBeTrue("no title for the group {$group}");
        }
    });
});

describe('normalizing a definition', function () {
    it('fills what it leaves out', function () {
        expect(ConfigurationDefinition::normalize('plain', []))->toBe([
            'name' => 'plain', 'type' => 'string', 'default' => null, 'label' => 'Plain', 'description' => null, 'group' => 'general',
            'options' => null, 'editor' => null, 'validations' => '', 'persistent' => false, 'personalized' => false,
            'aspect' => null, 'secret' => false, 'origin' => 'profile',
        ]);
    });

    it('takes the label, description and group of a standard name', function () {
        $definition = ConfigurationDefinition::normalize('hpa-minPods', ['type' => 'int']);

        expect($definition)->toMatchArray(['label' => 'Minimum replicas', 'group' => 'scaling'])
            ->and($definition['description'])->not->toBeNull();
    });

    it('keeps what the definition declares over what a standard name says', function () {
        $definition = ConfigurationDefinition::normalize('hpa-minPods', ['label' => 'Mine', 'description' => 'Mine too', 'group' => 'mine']);

        expect($definition)->toMatchArray(['label' => 'Mine', 'description' => 'Mine too', 'group' => 'mine']);
    });

    it('groups a name that is nobody\'s standard by its first part', function () {
        expect(ConfigurationDefinition::normalize('res-cpu', [])['group'])->toBe('res')
            ->and(ConfigurationDefinition::normalize('cpu', [])['group'])->toBe('general');
    });

    it('keeps the keys of its own that a plugin gives it', function () {
        expect(ConfigurationDefinition::normalize('plain', ['plugin_key' => 'kept']))->toHaveKey('plugin_key', 'kept');
    });

    it('says a password is a secret, and where the definition is from', function () {
        expect(ConfigurationDefinition::normalize('token', ['type' => 'password'], ConfigurationDefinition::PLAN))
            ->toMatchArray(['secret' => true, 'origin' => 'plan']);
    });
});

describe('rules', function () {
    it('are the definition\'s, with the one its type implies', function () {
        expect(ConfigurationDefinition::rules(['type' => 'string', 'validations' => 'nullable|max:5']))->toBe(['nullable', 'max:5', 'string'])
            ->and(ConfigurationDefinition::rules(['type' => 'bool', 'validations' => 'boolean']))->toBe(['boolean'])
            ->and(ConfigurationDefinition::rules(['type' => 'yaml']))->toBe(['array']);
    });

    it('allow only text to be empty', function () {
        expect(ConfigurationDefinition::rules(['type' => 'int', 'validations' => 'nullable|integer']))->toBe(['integer'])
            ->and(ConfigurationDefinition::rules(['type' => 'enum', 'validations' => ['nullable']]))->toBe(['nullable', 'string']);
    });
});

describe('rules for a plan', function () {
    it('allow a blank where the definition says nothing, and take what it says as it is', function () {
        expect(ConfigurationDefinition::rules(['type' => 'int'], true))->toBe(['nullable', 'integer'])
            ->and(ConfigurationDefinition::rules(['type' => 'yaml'], true))->toBe(['nullable', 'array'])
            ->and(ConfigurationDefinition::rules(['type' => 'bool'], true))->toBe(['boolean'])
            ->and(ConfigurationDefinition::rules(['type' => 'int', 'validations' => 'integer|required|min:0'], true))->toBe(['integer', 'required', 'min:0']);
    });
});

describe('casting', function () {
    it('keeps a value as its type keeps it', function () {
        expect(ConfigurationDefinition::cast(['type' => 'int'], '7'))->toBe(7)
            ->and(ConfigurationDefinition::cast(['type' => 'bool'], '1'))->toBeTrue()
            ->and(ConfigurationDefinition::cast(['type' => 'bool'], '0'))->toBeFalse()
            ->and(ConfigurationDefinition::cast(['type' => 'yaml'], ['a' => 'b']))->toBe(['a' => 'b'])
            ->and(ConfigurationDefinition::cast(['type' => 'json'], '{"a": 1}'))->toBe(['a' => 1])
            ->and(ConfigurationDefinition::cast(['type' => 'string'], null))->toBe('')
            ->and(ConfigurationDefinition::cast([], 5))->toBe('5');
    });

    it('encrypts a password', function () {
        $cast = ConfigurationDefinition::cast(['type' => 'password'], 'hunter2');

        expect($cast)->not->toBe('hunter2')->and(Crypt::decryptString($cast))->toBe('hunter2');
    });
});

describe('read by the pages', function () {
    it('gives the admin\'s page a standard name\'s label, description and group', function () {
        $app_instance = Fixtures::instance([], [], [
            'resources-requests-cpu' => ['name' => 'resources-requests-cpu', 'type' => 'string'],
            'ingress-tls' => ['name' => 'ingress-tls', 'type' => 'bool', 'label' => 'Secure'],
        ]);

        expect(formField($app_instance, 'resources-requests-cpu'))->toMatchArray(['label' => 'CPU request', 'group' => 'resources', 'added' => true])
            ->and(formField($app_instance, 'resources-requests-cpu')['description'])->not->toBeNull()
            ->and(formField($app_instance, 'ingress-tls'))->toMatchArray(['label' => 'Secure', 'group' => 'ingress'])
            ->and(formField($app_instance, 'plain'))->toMatchArray(['label' => 'Plain', 'group' => 'general', 'description' => null]);
    });

    it('keeps what is fixed at activation, and what the customer edits, in cards of their own', function () {
        $app_instance = Fixtures::instance([], [], ['hpa-enabled' => ['name' => 'hpa-enabled', 'type' => 'bool', 'persistent' => true]]);

        expect(formField($app_instance, 'hpa-enabled')['group'])->toBe('install')
            ->and(formField($app_instance, 'custom')['group'])->toBe('customer');
    });

    it('gives the customer\'s page a label and a description', function () {
        $field = collect(CustomerSettings::fields(Fixtures::instance()->fresh()))->keyBy('name')['custom'];

        expect($field)->toMatchArray(['label' => 'Custom', 'description' => null]);
    });

    it('gives the plan\'s page the same label and group', function () {
        $app_instance = Fixtures::instance();
        $configs = ApplicationFacade::configurations($app_instance->application, $app_instance->plan, true);

        expect($configs['plain'])->toMatchArray(['label' => 'Plain', 'group' => 'general', 'value' => 'default-plain', 'persistent' => false])
            ->and($configs['fixed'])->toMatchArray(['persistent' => true, 'value' => 'default-fixed']);
    });
});
