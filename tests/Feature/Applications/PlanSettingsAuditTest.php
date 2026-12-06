<?php

use App\Support\InstanceSettings\PlanSettingsAudit;
use Illuminate\Support\Facades\DB;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * `settings:audit --plans`: what the app plans hold of the configurations (docs/app-plan-settings-plan.md, Slice 0).
 * It reads, and changes nothing.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

it('counts the values that are the profile\'s default, the ones chosen, and the ones not stored yet', function () {
    Fixtures::instance(['plain' => 'default-plain', 'fixed' => 'chosen']);

    $report = (new PlanSettingsAudit)->run();

    // The profile declares seven: two are stored
    expect($report['values'])->toBe(['default' => 1, 'changed' => 1, 'unstored' => 5]);
});

it('says which names a plan holds a value for that nothing declares', function () {
    $app_instance = Fixtures::instance(['plain' => 'x', 'ghost' => 'y', 'extra' => 'z'], [], ['extra' => ['name' => 'extra', 'type' => 'string']]);

    $report = (new PlanSettingsAudit)->run();

    expect($report['undeclared']['examples'])->toBe(["plan {$app_instance->plan_id}: ghost"]);
});

it('says which settings a plan adds under a name it should not have', function () {
    $app_instance = Fixtures::instance([], [], [
        'plain' => ['name' => 'plain', 'type' => 'string'],
        'chart.name' => ['name' => 'chart.name', 'type' => 'string'],
        '9lives' => ['name' => '9lives', 'type' => 'string'],
        'fine-name' => ['name' => 'fine-name', 'type' => 'string'],
    ]);
    $id = $app_instance->plan_id;

    $report = (new PlanSettingsAudit)->run();

    expect($report['refused_names']['examples'])->toBe([
        "plan {$id}: plain (the profile declares it)",
        "plan {$id}: chart.name (reserved under `override`)",
        "plan {$id}: 9lives (not a name)",
    ]);
});

it('says which settings the apps on a plan keep a value of their own for', function () {
    $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned'], 'configurations' => ['fixed' => 'copied']]);

    $report = (new PlanSettingsAudit)->run();

    expect($report['kept']['examples'])->toBe([
        "plan {$app_instance->plan_id}: fixed kept by 1 of 1 apps",
        "plan {$app_instance->plan_id}: plain kept by 1 of 1 apps",
    ]);
});

it('has nothing to report for a plan every app follows', function () {
    Fixtures::instance(['plain' => 'plan-plain']);

    $report = (new PlanSettingsAudit)->run();

    foreach (['undeclared', 'refused_names', 'kept'] as $finding) {
        expect($report[$finding]['count'])->toBe(0);
    }
});

it('changes nothing', function () {
    Fixtures::instance(['ghost' => 'y'], ['override' => ['plain' => 'pinned']]);
    $before = DB::table('app_plans')->orderBy('id')->get()->toArray();

    (new PlanSettingsAudit)->run();
    $this->artisan('settings:audit', ['--plans' => true])->assertSuccessful();
    $this->artisan('settings:audit', ['--plans' => true, '--json' => true])->assertSuccessful();

    expect(DB::table('app_plans')->orderBy('id')->get()->toArray())->toEqual($before);
});
