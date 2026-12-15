<?php

use App\AppPlan;
use App\AppVersion;
use App\AppVersionGroup;
use App\Support\PlanHistory\PlanDraftException;
use App\Support\PlanHistory\PlanDrafts;
use Illuminate\Support\Arr;

/**
 * The life of a plan's draft (docs/plan-config-drafts-plan.md, section 2): cut for a version that is not enabled,
 * kept apart from the live plan, and published over it.
 */
function planWithVersions(array $settings = []): array
{
    $plan = AppPlan::factory()->create(['settings' => array_replace_recursive([
        'base' => ['max' => null, 'price' => 5],
        'configurations' => ['fake-config' => true, 'replicas' => 1],
    ], $settings)]);
    $group = $plan->versionGroup();
    $live = AppVersion::factory()->create(['application_id' => $plan->application_id, 'version_group_id' => $group->id, 'name' => '1.0.0', 'status' => 'active']);
    $next = AppVersion::factory()->create(['application_id' => $plan->application_id, 'version_group_id' => $group->id, 'name' => '2.0.0', 'status' => 'testing']);

    return [$plan->refresh(), $live, $next];
}

function editDraft($draft, string $path, mixed $value): void
{
    $snapshot = $draft->snapshot;
    Arr::set($snapshot, $path, $value);
    $draft->update(['snapshot' => $snapshot]);
}

it('offers the versions of the plans group that are not enabled', function () {
    [$plan, , $next] = planWithVersions();
    AppVersion::factory()->create(['application_id' => $plan->application_id, 'version_group_id' => AppVersionGroup::factory()->create()->id, 'status' => 'testing']);

    expect(app(PlanDrafts::class)->candidates($plan)->pluck('id')->all())->toBe([$next->id]);
});

it('cuts a draft from the plan as it is, leaving the plan alone', function () {
    [$plan, , $next] = planWithVersions();

    $draft = app(PlanDrafts::class)->create($plan, $next, 'for 2.0.0');

    expect($draft->target_version_id)->toBe($next->id)
        ->and($draft->snapshot)->toBe($draft->base)
        ->and($draft->snapshot['settings']['configurations'])->toBe(['fake-config' => true, 'replicas' => 1])
        ->and($draft->base_revision_id)->toBe($plan->revisions()->reorder('number', 'desc')->value('id'))
        ->and($plan->revisions()->count())->toBe(1)
        ->and(app(PlanDrafts::class)->isBehind($draft))->toBeFalse();
});

it('refuses a second draft, an enabled version and a version of another group', function () {
    [$plan, $live, $next] = planWithVersions();
    $drafts = app(PlanDrafts::class);
    $foreign = AppVersion::factory()->create(['application_id' => $plan->application_id, 'version_group_id' => AppVersionGroup::factory()->create()->id, 'status' => 'testing']);

    expect(fn () => $drafts->create($plan, $live))->toThrow(PlanDraftException::class, 'already enabled')
        ->and(fn () => $drafts->create($plan, $foreign))->toThrow(PlanDraftException::class, 'version group');

    $drafts->create($plan, $next);

    expect(fn () => $drafts->create($plan, $next))->toThrow(PlanDraftException::class, 'already has a draft');
});

it('points the draft at another version and discards it, never touching the live plan', function () {
    [$plan, , $next] = planWithVersions();
    $newer = AppVersion::factory()->create(['application_id' => $plan->application_id, 'version_group_id' => $plan->versionGroup()->id, 'name' => '2.0.1', 'status' => 'testing']);
    $drafts = app(PlanDrafts::class);
    $draft = $drafts->create($plan, $next);
    editDraft($draft, 'settings.configurations.replicas', 3);

    $drafts->retarget($draft, $newer);
    expect($draft->refresh()->target_version_id)->toBe($newer->id)
        ->and($draft->snapshot['settings']['configurations']['replicas'])->toBe(3)
        ->and($plan->refresh()->setting('configurations.replicas'))->toBe(1);

    $drafts->discard($plan);
    expect($plan->draft()->exists())->toBeFalse()
        ->and($plan->refresh()->setting('configurations.replicas'))->toBe(1);
});

it('says what changed on the live plan since the draft was cut, and carries the draft over it', function () {
    [$plan, , $next] = planWithVersions();
    $drafts = app(PlanDrafts::class);
    $draft = $drafts->create($plan, $next);
    editDraft($draft, 'settings.configurations.fake-config', false);

    $plan->updateSetting('configurations.replicas', 2);

    expect($drafts->isBehind($draft->refresh()))->toBeTrue()
        ->and($drafts->liveChanges($draft))->toBe(['settings.configurations.replicas'])
        ->and($drafts->rebase($draft))->toBe([]);

    $draft->refresh();
    expect($draft->snapshot['settings']['configurations'])->toBe(['fake-config' => false, 'replicas' => 2])
        ->and($drafts->isBehind($draft))->toBeFalse();
});

it('stops a rebase at a conflict until a side is named', function () {
    [$plan, , $next] = planWithVersions();
    $drafts = app(PlanDrafts::class);
    $draft = $drafts->create($plan, $next);
    editDraft($draft, 'settings.configurations.replicas', 5);
    $plan->updateSetting('configurations.replicas', 2);

    expect($drafts->rebase($draft->refresh()))->toBe(['settings.configurations.replicas'])
        ->and($draft->refresh()->snapshot['settings']['configurations']['replicas'])->toBe(5)
        ->and($drafts->isBehind($draft))->toBeTrue();

    expect($drafts->rebase($draft, ['settings.configurations.replicas' => 'live']))->toBe([])
        ->and($draft->refresh()->snapshot['settings']['configurations']['replicas'])->toBe(2);
});

it('publishes a draft of an enabled version as a revision of its own, keeping prices and secrets', function () {
    [$plan, , $next] = planWithVersions(['secrets' => ['api' => 'encrypted']]);
    $drafts = app(PlanDrafts::class);
    $draft = $drafts->create($plan, $next);
    editDraft($draft, 'settings.configurations.replicas', 4);
    $next->update(['status' => 'active']);

    expect($drafts->publish($draft->refresh()))->toBeTrue();

    $plan->refresh();
    $latest = $plan->revisions()->reorder('number', 'desc')->first();
    expect($plan->setting('configurations.replicas'))->toBe(4)
        ->and($plan->setting('base.price'))->toBe(5)
        ->and($plan->setting('secrets'))->toBe(['api' => 'encrypted'])
        ->and($latest->source)->toBe('publish')
        ->and($latest->changed)->toBe(['settings.configurations.replicas'])
        ->and($plan->draft()->exists())->toBeFalse();
});

it('does not publish a draft of a version that is not enabled, or one the plan has moved on from', function () {
    [$plan, , $next] = planWithVersions();
    $drafts = app(PlanDrafts::class);
    $draft = $drafts->create($plan, $next);
    editDraft($draft, 'settings.configurations.replicas', 4);

    expect(fn () => $drafts->publish($draft->refresh()))->toThrow(PlanDraftException::class, 'not enabled yet')
        ->and($plan->refresh()->setting('configurations.replicas'))->toBe(1);

    $plan->updateSetting('configurations.fake-config', false);

    // With its version, a draft behind the plan still waits for a rebase
    expect(fn () => $drafts->publish($draft->refresh(), with_version: true))->toThrow(PlanDraftException::class, 'rebase')
        ->and($plan->draft()->exists())->toBeTrue();

    $drafts->rebase($draft->refresh());
    expect($drafts->publish($draft->refresh(), with_version: true))->toBeTrue()
        ->and($plan->refresh()->setting('configurations.replicas'))->toBe(4)
        ->and($plan->setting('configurations.fake-config'))->toBeFalse();
});
