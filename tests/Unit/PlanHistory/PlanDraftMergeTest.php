<?php

use App\Support\PlanHistory\PlanDraftMerge;

/**
 * Carrying a draft onto the live plan as it is now (docs/plan-config-drafts-plan.md, section 2).
 */
it('takes what changed on one side only, and what both changed the same way', function () {
    $base = ['configurations' => ['a' => 1, 'b' => 1, 'c' => 1, 'd' => 1]];
    $live = ['configurations' => ['a' => 2, 'b' => 1, 'c' => 3, 'd' => 1]];
    $draft = ['configurations' => ['a' => 2, 'b' => 5, 'c' => 1, 'd' => 1]];

    $result = PlanDraftMerge::merge($base, $live, $draft);

    expect($result['conflicts'])->toBe([])
        // a: both made it 2; b: only the draft; c: only live; d: nobody
        ->and($result['merged'])->toBe(['configurations' => ['a' => 2, 'b' => 5, 'c' => 3, 'd' => 1]]);
});

it('keeps what was added or removed on one side, and walks into maps so neighbours do not conflict', function () {
    $base = ['configurations' => ['gone-live' => 1, 'gone-draft' => 1]];
    $live = ['configurations' => ['added-live' => 'x']];
    $draft = ['configurations' => ['gone-live' => 1, 'added-draft' => 'y']];

    $result = PlanDraftMerge::merge($base, $live, $draft);

    expect($result['conflicts'])->toBe([])
        ->and($result['merged'])->toBe(['configurations' => ['added-live' => 'x', 'added-draft' => 'y']]);
});

it('leaves a setting changed differently on both sides out, until a side is named', function () {
    $base = ['configurations' => ['a' => 1, 'b' => 1], 'web_server_id' => 1];
    $live = ['configurations' => ['a' => 2, 'b' => 1], 'web_server_id' => 2];
    $draft = ['configurations' => ['a' => 3, 'b' => 4], 'web_server_id' => 1];

    $result = PlanDraftMerge::merge($base, $live, $draft);

    expect($result['conflicts'])->toBe(['configurations.a'])
        ->and($result['merged']['configurations'])->toBe(['b' => 4])
        ->and($result['merged']['web_server_id'])->toBe(2);

    expect(PlanDraftMerge::merge($base, $live, $draft, ['configurations.a' => 'live']))
        ->toBe(['merged' => ['configurations' => ['a' => 2, 'b' => 4], 'web_server_id' => 2], 'conflicts' => []])
        ->and(PlanDraftMerge::merge($base, $live, $draft, ['configurations.a' => 'draft'])['merged']['configurations']['a'])->toBe(3);
});

it('treats a list as one value, and a value kept as null as different from one that is gone', function () {
    $base = ['hosts' => ['a'], 'x' => null];
    $live = ['hosts' => ['a', 'b'], 'x' => null];
    $draft = ['hosts' => ['a', 'c']];

    $result = PlanDraftMerge::merge($base, $live, $draft);

    // The draft removed x; live kept it as it was
    expect($result['conflicts'])->toBe(['hosts'])
        ->and($result['merged'])->toBe([])
        ->and(PlanDraftMerge::conflicts($base, $base, $draft))->toBe([]);
});
