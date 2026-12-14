<?php

use App\AppPlan;
use App\Support\PlanHistory\PlanRevisions;
use App\User;
use Illuminate\Support\Facades\Schema;

/**
 * The history of an app plan (docs/plan-config-drafts-plan.md, section 1): a revision each time the plan is left in a
 * state it was not in, and none for what the history does not keep.
 */
function planWith(array $settings = []): AppPlan
{
    return AppPlan::factory()->create(['settings' => array_replace_recursive([
        'base' => ['max' => null, 'price' => 5, 'storage' => null, 'price_id' => 'price_base'],
        'configurations' => ['fake-config' => true],
    ], $settings)]);
}

it('keeps the state a plan was made in as its first revision', function () {
    $plan = planWith();

    $revision = $plan->revisions()->first();

    expect($plan->revisions()->count())->toBe(1)
        ->and($revision->number)->toBe(1)
        ->and($revision->source)->toBe('created')
        ->and($revision->changed)->toBeNull()
        ->and($revision->snapshot['settings']['configurations'])->toBe(['fake-config' => true]);
});

it('keeps each state the plan is left in, with what changed and who changed it', function () {
    $user = User::factory()->create();
    $plan = planWith();

    $this->actingAs($user);
    $plan->updateSetting('configurations.fake-config', false);
    $plan->updateSetting('configurations.replica-count', 3);

    $revisions = $plan->revisions()->get();

    expect($revisions->pluck('number')->all())->toBe([1, 2, 3])
        ->and($revisions[1]->changed)->toBe(['settings.configurations.fake-config'])
        ->and($revisions[1]->user_id)->toBe($user->id)
        ->and($revisions[2]->changed)->toBe(['settings.configurations.replica-count'])
        ->and($revisions[2]->snapshot['settings']['configurations'])->toBe(['fake-config' => false, 'replica-count' => 3]);
});

it('keeps nothing for a save that changes nothing the history keeps', function () {
    $plan = planWith(['secrets' => ['api' => 'one']]);

    $plan->name = 'Renamed';
    $plan->save();
    $plan->updateSetting('configurations.fake-config', true);
    // Prices and secrets are not the history's: they belong to billing and to the secrets page
    $plan->updateSetting('base.price', 9);
    $plan->updateSetting('base.price_id', 'price_other');
    $plan->updateSetting('secrets.api', 'two');

    expect($plan->revisions()->count())->toBe(1)
        ->and($plan->revisions()->first()->snapshot['settings'])->not->toHaveKey('secrets')
        ->and($plan->revisions()->first()->snapshot['settings']['base'])->not->toHaveKeys(['price', 'price_id']);
});

it('keeps a change to the features of a plan', function () {
    $plan = planWith();

    $plan->features = [['name' => 'Support', 'description' => 'Email']];
    $plan->save();

    expect($plan->revisions()->count())->toBe(2)
        ->and($plan->revisions()->orderByDesc('number')->first()->changed)->toBe(['features']);
});

it('keeps the state before its first change for a plan that was saved before there was a history', function () {
    $plan = planWith();
    $plan->revisions()->delete();

    $plan->updateSetting('configurations.fake-config', false);

    $revisions = $plan->revisions()->get();

    expect($revisions->pluck('source')->all())->toBe(['baseline', 'system'])
        ->and($revisions[0]->snapshot['settings']['configurations'])->toBe(['fake-config' => true])
        ->and($revisions[1]->snapshot['settings']['configurations'])->toBe(['fake-config' => false])
        ->and($revisions[1]->changed)->toBe(['settings.configurations.fake-config']);
});

it('records a change under the source it was made as, and only while it is', function () {
    $plan = planWith();

    PlanRevisions::as(PlanRevisions::BULK_EDIT, fn () => $plan->updateSetting('configurations.fake-config', false), 'Edited with two other plans');
    $plan->updateSetting('configurations.fake-config', true);

    $revisions = $plan->revisions()->get();

    expect($revisions[1])->source->toBe('bulk_edit')->note->toBe('Edited with two other plans')
        // Outside a request, with nothing saying otherwise, it is the system's
        ->and($revisions[2])->source->toBe('system')->note->toBeNull();
});

it('does not fail a save when its history can not be kept', function () {
    $plan = planWith();
    Schema::drop('app_plan_revisions');

    $plan->updateSetting('configurations.fake-config', false);

    expect($plan->fresh()->setting('configurations.fake-config'))->toBeFalse();
});
