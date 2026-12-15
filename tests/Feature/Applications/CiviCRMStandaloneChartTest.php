<?php

use Tests\Support\Applications\VolumeFixtures as Fixtures;

/**
 * CiviCRM Standalone on the HelmForge generic chart, running the official civicrm/civicrm image,
 * which is configured by environment variables.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
});

function civicrmValues(array $configurations = []): array
{
    return Fixtures::values(Fixtures::migrated(Fixtures::instance('civicrm-standalone', $configurations)));
}

/** @return array<string, string|null> the value of each env var that has one */
function civicrmEnv(array $env): array
{
    return array_column($env, 'value', 'name');
}

it('is told where its database is, and what its address is, in the image\'s own variables', function () {
    $env = civicrmEnv(civicrmValues()['env']);

    expect($env)->toHaveKeys(['CIVICRM_DB_HOST', 'CIVICRM_DB_PORT', 'CIVICRM_DB_NAME', 'CIVICRM_DB_USER', 'CIVICRM_UF_BASEURL', 'PHP_MEMORY_LIMIT'])
        ->and($env['CIVICRM_DB_PORT'])->toBe('3306')
        ->and($env['PHP_MEMORY_LIMIT'])->toBe('512M');
});

it('keeps the database password out of the values', function () {
    $password = collect(civicrmValues()['env'])->firstWhere('name', 'CIVICRM_DB_PASSWORD');

    expect($password)->toHaveKey('valueFrom.secretKeyRef');
});

it('runs the image on the generic chart, as www-data and with the capabilities Apache needs to become it', function () {
    $values = civicrmValues();

    expect($values['image']['repository'])->toBe('docker.io/civicrm/civicrm')
        ->and($values['service']['port'])->toBe(80)
        ->and($values['podSecurityContext'])->toBe(['fsGroup' => 33])
        ->and($values['securityContext']['capabilities']['add'])->toContain('NET_BIND_SERVICE', 'SETUID', 'SETGID')
        // Not two pods on a volume that one can be attached to
        ->and($values['updateStrategy'])->toBe(['type' => 'Recreate', 'rollingUpdate' => null]);
});

describe('the install step', function () {
    it('is not there unless the plan turns it on', function () {
        expect(civicrmValues())->not->toHaveKey('initContainers');
    });

    it('has no probes, which an init container can not have', function () {
        $values = civicrmValues(['install-enabled' => true]);

        expect($values)->not->toHaveKeys(['readinessProbe', 'startupProbe', 'livenessProbe'])
            ->and($values['initContainers'][0])->not->toHaveKeys(['readinessProbe', 'startupProbe'])
            ->and($values['containers'][0]['readinessProbe']['httpGet']['path'])->toBe('/civicrm/login');
    });

    it('runs the image\'s installer as www-data, with the admin, once the plan turns it on', function () {
        $installer = civicrmValues(['install-enabled' => true, 'civicrm-username' => 'root'])['initContainers'][0];

        expect($installer['command'][2])->toContain('civicrm-docker-install')
            ->and($installer['command'][2])->toContain('/var/www/html/private/civicrm.settings.php')
            ->and($installer['securityContext'])->toBe(['runAsUser' => 33, 'runAsGroup' => 33])
            ->and(civicrmEnv($installer['env'])['CIVICRM_ADMIN_USER'])->toBe('root')
            // The password is read from the Secret, like the database's
            ->and(collect($installer['env'])->firstWhere('name', 'CIVICRM_ADMIN_PASS'))->toHaveKey('valueFrom.secretKeyRef');
    });
});
