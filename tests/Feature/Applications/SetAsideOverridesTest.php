<?php

use App\AppInstance;
use App\Support\InstanceSettings\IgnoredOverrides;
use Illuminate\Support\Facades\DB;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * The overrides of a persistent configuration were never read, and an override is read for every configuration now
 * (docs/instance-settings-plan.md, Slice 2): the migration sets them aside, so that no app changes for what an admin
 * typed some time ago, and down() puts them back.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function setAside(string $direction = 'up'): void
{
    (require base_path('database/migrations/2026_12_04_000000_set_aside_overrides_that_were_not_read.php'))->{$direction}();
}

function storedRow(AppInstance $app_instance): object
{
    return DB::table('app_instances')->where('id', $app_instance->id)->first();
}

it('moves an override of a persistent configuration to where nothing reads it', function () {
    $app_instance = Fixtures::instance(['fixed' => 'plan-fixed'], ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'pinned', 'plain' => 'kept']]);

    setAside();

    $settings = $app_instance->fresh()->settings;

    expect($settings['override'])->toBe(['plain' => 'kept'])
        ->and($settings['legacy'])->toBe(['ignored_overrides' => ['fixed' => 'pinned']])
        ->and($settings['configurations'])->toBe(['fixed' => 'copied']);
});

it('leaves the app with the value it had: what the instance held', function () {
    $app_instance = Fixtures::instance(['fixed' => 'plan-fixed'], ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'pinned']]);

    // The rule is the new one: this override would apply
    expect(Fixtures::value($app_instance, 'fixed'))->toBe('pinned');

    setAside();

    expect(Fixtures::value($app_instance, 'fixed'))->toBe('copied');
});

it('moves it for a configuration that is persistent and personalized, and for one the plan makes persistent', function () {
    $app_instance = Fixtures::instance(
        [],
        ['override' => ['fixed-custom' => 'one', 'extra' => 'two']],
        ['extra' => ['name' => 'extra', 'type' => 'string', 'persistent' => true]],
    );

    setAside();

    $settings = $app_instance->fresh()->settings;

    expect($settings['override'])->toBe([])
        ->and($settings['legacy']['ignored_overrides'])->toBe(['fixed-custom' => 'one', 'extra' => 'two']);
});

it('keeps an override that was read', function (array $override) {
    $app_instance = Fixtures::instance([], ['override' => $override]);

    setAside();

    expect($app_instance->fresh()->settings)->toBe(['override' => $override]);
})->with([
    'of a configuration that is not persistent' => [['plain' => 'pinned']],
    'of one that is personalized' => [['custom' => 'pinned']],
    'of a name nothing declares, which the app reads' => [['username' => 'Administrator']],
    'under the names the charts keep' => [['chart' => ['values' => ['fullNameOverride' => 'acme-demo-1']], 'pvc' => ['name' => 'claim']]],
]);

it('leaves alone an instance with nothing to move, to the row', function () {
    $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['override' => ['plain' => 'pinned'], 'availability' => ['since' => '2026-01-01']]);
    $before = storedRow($app_instance);

    setAside();

    expect(storedRow($app_instance))->toEqual($before);
});

it('changes only the settings of one that it moves, and not when it was updated', function () {
    $app_instance = Fixtures::instance([], ['override' => ['fixed' => 'pinned'], 'availability' => ['since' => '2026-01-01']]);
    $before = storedRow($app_instance);

    setAside();

    $after = storedRow($app_instance);

    expect($after->updated_at)->toBe($before->updated_at)
        ->and($after->status)->toBe($before->status)
        ->and(json_decode($after->settings, true)['availability'])->toBe(['since' => '2026-01-01']);
});

it('is the same when it is run again', function () {
    $app_instance = Fixtures::instance([], ['override' => ['fixed' => 'pinned']]);

    setAside();
    $once = storedRow($app_instance)->settings;
    setAside();

    expect(storedRow($app_instance)->settings)->toBe($once);
});

it('puts back what it moved, as it was', function () {
    $settings = ['configurations' => ['fixed' => 'copied'], 'override' => ['fixed' => 'pinned', 'plain' => 'kept']];
    $app_instance = Fixtures::instance([], $settings);

    setAside();
    setAside('down');

    // It comes back at the end of the overrides, which is the same overrides
    expect($app_instance->fresh()->settings)->toEqual($settings);
});

it('does not put back what was never set aside', function () {
    $app_instance = Fixtures::instance([], ['override' => ['plain' => 'kept']]);

    setAside('down');

    expect($app_instance->fresh()->settings)->toBe(['override' => ['plain' => 'kept']]);
});

it('says what it would do to an instance, and changes nothing', function () {
    $app_instance = Fixtures::instance([], ['override' => ['fixed' => 'pinned']]);

    $settings = IgnoredOverrides::setAside($app_instance);

    expect($settings['legacy']['ignored_overrides'])->toBe(['fixed' => 'pinned'])
        ->and($app_instance->fresh()->settings)->toBe(['override' => ['fixed' => 'pinned']])
        ->and(IgnoredOverrides::setAside(Fixtures::instance()))->toBeNull();
});
