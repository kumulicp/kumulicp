<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;

/**
 * The migration that removes what the rule change set aside (docs/instance-settings-plan.md, Slice 6): the overrides
 * that were never read, and `legacy` with them, and nothing else.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

function removeSetAside(): void
{
    (require base_path('database/migrations/2026_12_05_000000_remove_overrides_that_were_set_aside.php'))->up();
}

// The settings as they are stored, whatever the model would make of them
function storedSettings(int $id): array
{
    return json_decode(DB::table('app_instances')->where('id', $id)->value('settings'), true);
}

it('removes what was set aside, and `legacy` when nothing else is in it', function () {
    $app_instance = Fixtures::instance([], ['override' => ['plain' => 'kept'], 'legacy' => ['ignored_overrides' => ['fixed' => 'typed long ago']]]);

    removeSetAside();

    expect(storedSettings($app_instance->id))->toBe(['override' => ['plain' => 'kept']]);
});

it('keeps the rest of `legacy`', function () {
    $app_instance = Fixtures::instance([], ['legacy' => ['ignored_overrides' => ['fixed' => 'x'], 'other' => 1]]);

    removeSetAside();

    expect(storedSettings($app_instance->id))->toBe(['legacy' => ['other' => 1]]);
});

it('leaves an app that had nothing set aside as it is', function () {
    $app_instance = Fixtures::instance(['plain' => 'plan-plain'], ['configurations' => ['fixed' => 'copied'], 'override' => ['plain' => 'pinned']]);
    $before = storedSettings($app_instance->id);

    removeSetAside();

    expect(storedSettings($app_instance->id))->toBe($before);
});
