<?php

use App\Support\InstanceSettings\SettingsAudit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;
use Tests\Support\Applications\VolumeFixtures;

/**
 * `settings:audit`: what the app instances keep in their settings, and what is odd about it
 * (docs/instance-settings-plan.md, Slice 0). It reads, and changes nothing.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// An instance of the plugin-style app whose settings have one of everything the audit looks for
function auditedInstance(): App\AppInstance
{
    return Fixtures::instance(['plain' => 'plan-plain', 'fixed' => 'plan-fixed'], [
        'configurations' => ['plain' => 'dead', 'fixed' => 'copied', 'ghost' => 'nobody declares this'],
        'override' => [
            'plain' => 'pinned',
            'fixed' => 'pinned over what was copied',
            'mystery' => 'nobody declares this either',
            'custom' => null,
            'chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']],
            'pvc' => ['name' => 'claim'],
        ],
        'features' => [
            'a' => ['name' => 'a', 'status' => 'enabled', 'override' => true],
            'b' => ['name' => 'b', 'status' => 'enabled', 'settings' => []],
        ],
        // What the migration set aside, because it was not read
        'legacy' => ['ignored_overrides' => ['fixed-custom' => 'typed long ago']],
        'odd_key' => 1,
        'chart_storage' => 5,
    ]);
}

it('says which overrides were set aside, which values nothing reads, and which names nothing declares', function () {
    $app_instance = auditedInstance();
    $id = $app_instance->id;

    $report = (new SettingsAudit)->run();

    expect($report['ignored_overrides']['examples'])->toBe(["{$id}: fixed-custom"])
        ->and($report['dead_values']['examples'])->toBe(["{$id}: plain"])
        ->and($report['undeclared']['examples'])->toEqualCanonicalizing(["{$id}: ghost (configurations)", "{$id}: mystery (override)"]);
});

it('says where an override and the instance\'s own value are both there, and which one wins', function () {
    $app_instance = auditedInstance();
    $id = $app_instance->id;

    $report = (new SettingsAudit)->run();

    // An override is read for every configuration, so it wins, a persistent one's included
    expect($report['both_layers']['examples'])->toEqualCanonicalizing([
        "{$id}: plain (the override wins)",
        "{$id}: fixed (the override wins)",
    ]);
});

it('counts a null as a value', function () {
    $app_instance = auditedInstance();

    $report = (new SettingsAudit)->run();

    expect($report['null_values']['examples'])->toBe(["{$app_instance->id}: override.custom"]);
});

it('says what shapes the features are in, and which are overridden', function () {
    $app_instance = auditedInstance();

    $report = (new SettingsAudit)->run();

    expect($report['feature_shapes'])->toBe(['name,override,status' => 1, 'name,settings,status' => 1])
        ->and($report['feature_overrides']['examples'])->toBe(["{$app_instance->id}: a"]);
});

it('says who still has the keys the volume stack takes out, and the release\'s name', function () {
    $app_instance = auditedInstance();

    $report = (new SettingsAudit)->run();

    expect($report['legacy_volume_keys']['examples'])->toEqualCanonicalizing(["{$app_instance->id}: chart_storage", "{$app_instance->id}: override.pvc"])
        ->and($report['release_names']['examples'])->toBe(["{$app_instance->id}: override.chart"]);
});

it('lists the top-level keys nothing knows, and counts the ones that are known', function () {
    auditedInstance();

    $report = (new SettingsAudit)->run();

    expect(array_keys($report['unknown_keys']))->toBe(['odd_key'])
        ->and($report['keys']['configurations'])->toBe([SettingsAudit::PLUGIN => 1])
        ->and($report['keys']['chart_storage'])->toBe([SettingsAudit::PLUGIN => 1]);
});

it('tells an app of the core from an app of a plugin', function () {
    auditedInstance();
    $wordpress = VolumeFixtures::instance('wordpress');
    $wordpress->settings = ['wordpress_only' => true];
    $wordpress->save();

    $report = (new SettingsAudit)->run();

    expect($report['keys']['wordpress_only'])->toBe([SettingsAudit::BUILT_IN => 1])
        ->and($report['keys']['odd_key'])->toBe([SettingsAudit::PLUGIN => 1]);
});

it('says which plans add a configuration with a flag of its own', function () {
    Fixtures::instance([], [], ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => true]]);

    $report = (new SettingsAudit)->run();

    expect($report['plans_with_flags']['count'])->toBe(1)
        ->and($report['plans_with_flags']['examples'][0])->toEndWith(': extra has persistent');
});

it('has nothing to report for an instance that keeps only what is known and read', function () {
    Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned'], 'availability' => ['since' => '2026-01-01']]);

    $report = (new SettingsAudit)->run();

    foreach (['ignored_overrides', 'dead_values', 'undeclared', 'both_layers', 'null_values', 'feature_overrides', 'release_names', 'legacy_volume_keys'] as $finding) {
        expect($report[$finding]['count'])->toBe(0);
    }

    expect($report['unknown_keys'])->toBe([]);
});

it('changes nothing', function () {
    auditedInstance();
    $before = DB::table('app_instances')->orderBy('id')->get()->toArray();

    (new SettingsAudit)->run();
    $this->artisan('settings:audit')->assertSuccessful();

    expect(DB::table('app_instances')->orderBy('id')->get()->toArray())->toEqual($before);
});

it('prints the report, or all of it as JSON', function () {
    $app_instance = auditedInstance();

    $this->artisan('settings:audit')
        ->expectsOutputToContain('odd_key')
        ->assertSuccessful();

    Artisan::call('settings:audit', ['--json' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($report)->toHaveKeys(['instances', 'keys', 'unknown_keys', 'feature_shapes', 'ignored_overrides'])
        ->and($report['ignored_overrides']['examples'])->toBe(["{$app_instance->id}: fixed-custom"]);
});
