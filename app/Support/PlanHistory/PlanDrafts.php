<?php

namespace App\Support\PlanHistory;

use App\AppPlan;
use App\AppPlanDraft;
use App\AppVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/**
 * The life of a plan's draft (docs/plan-config-drafts-plan.md, section 2): cut from the plan for a version that is not
 * enabled yet, kept up to date with what changes live, and published over the live plan when its version is.
 */
class PlanDrafts
{
    public function __construct(private PlanRevisionRestore $restore = new PlanRevisionRestore) {}

    /**
     * The versions a draft of the plan can be for: those of its group that are not enabled.
     *
     * @return Collection<int, AppVersion>
     */
    public function candidates(AppPlan $plan): Collection
    {
        return AppVersion::query()
            ->where('version_group_id', $plan->versionGroup()->id)
            ->where('status', '!=', 'active')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The drafts that wait for the version to be enabled, with their plans.
     *
     * @return Collection<int, AppPlanDraft>
     */
    public function forVersion(AppVersion $version): Collection
    {
        return AppPlanDraft::query()->where('target_version_id', $version->id)->with('plan')->orderBy('app_plan_id')->get();
    }

    /**
     * Cuts a draft from the plan as it is now.
     */
    public function create(AppPlan $plan, AppVersion $version, ?string $note = null): AppPlanDraft
    {
        $this->assertCandidate($plan, $version);

        return DB::transaction(function () use ($plan, $version, $note) {
            // Lock the plan's row so two requests do not both cut one
            AppPlan::query()->whereKey($plan->getKey())->lockForUpdate()->first();

            if ($plan->draft()->exists()) {
                throw PlanDraftException::exists();
            }

            $snapshot = PlanSnapshot::of($plan);

            // A plan with no history yet has the state the draft is cut from kept as its first revision
            app(PlanRevisions::class)->record($plan, $snapshot);

            return $plan->draft()->create([
                'target_version_id' => $version->id,
                'base' => $snapshot,
                'base_revision_id' => $plan->revisions()->reorder('number', 'desc')->value('id'),
                'snapshot' => $snapshot,
                'user_id' => Auth::id(),
                'note' => $note,
            ]);
        });
    }

    /**
     * Points the draft at another version, as when 2.0.0 is dropped for 2.0.1; its settings stay.
     */
    public function retarget(AppPlanDraft $draft, AppVersion $version): AppPlanDraft
    {
        $this->assertCandidate($draft->plan()->firstOrFail(), $version);

        $draft->update(['target_version_id' => $version->id]);

        return $draft;
    }

    /**
     * The live plan is not touched.
     */
    public function discard(AppPlan $plan): void
    {
        $plan->draft()->delete();
    }

    /**
     * The settings that changed on the live plan since the draft was cut, as dotted paths.
     *
     * @return array<int, string>
     */
    public function liveChanges(AppPlanDraft $draft): array
    {
        // The plan as it is stored now, not as the draft last loaded it
        return PlanSnapshot::changed($draft->base, PlanSnapshot::of($draft->plan()->firstOrFail()));
    }

    /**
     * The paths changed live and in the draft in different ways since it was cut: what a rebase has to be told.
     *
     * @return array<int, string>
     */
    public function conflicts(AppPlanDraft $draft): array
    {
        return PlanDraftMerge::conflicts($draft->base, PlanSnapshot::of($draft->plan()->firstOrFail()), $draft->snapshot);
    }

    /**
     * What the plan's editor shows of its draft: the enabled version, the draft and how far behind it is, or the
     * versions one can be made for.
     *
     * @return array{live_version: string|null, draft: array<string, mixed>|null, candidates: array<int, array{id: int, name: string|null}>}
     */
    public function summary(AppPlan $plan): array
    {
        $draft = $plan->draft()->with('targetVersion')->first();

        return [
            'live_version' => $plan->activeVersion()?->name,
            'draft' => $draft ? [
                'id' => $draft->id,
                'version' => ['id' => $draft->targetVersion->id, 'name' => $draft->targetVersion->name],
                'enabled' => $draft->targetVersion->status === 'active',
                'live_changes' => count($this->liveChanges($draft)),
                'updated_at' => $draft->updated_at->toIso8601String(),
            ] : null,
            'candidates' => $draft ? [] : $this->candidates($plan)->map(fn (AppVersion $version) => ['id' => $version->id, 'name' => $version->name])->values()->all(),
        ];
    }

    public function isBehind(AppPlanDraft $draft): bool
    {
        return $this->liveChanges($draft) !== [];
    }

    /**
     * Carries the draft onto the plan as it is now. A setting changed live and in the draft in different ways is a
     * conflict, taken from the side `$take` names (path => `live` or `draft`). Returns the conflicts left, and then
     * the draft is as it was.
     *
     * @param  array<string, string>  $take
     * @return array<int, string>
     */
    public function rebase(AppPlanDraft $draft, array $take = []): array
    {
        return DB::transaction(function () use ($draft, $take) {
            $plan = $draft->plan()->lockForUpdate()->firstOrFail();

            $live = PlanSnapshot::of($plan);
            ['merged' => $merged, 'conflicts' => $conflicts] = PlanDraftMerge::merge($draft->base, $live, $draft->snapshot, $take);

            if ($conflicts === []) {
                $draft->update([
                    'base' => $live,
                    'base_revision_id' => $plan->revisions()->reorder('number', 'desc')->value('id'),
                    'snapshot' => $merged,
                ]);
            }

            return $conflicts;
        });
    }

    /**
     * Writes the draft over the live plan and removes it, together. Whether the plan changed.
     *
     * By hand it is only for a version that is already enabled, so a live plan never gets settings for a chart that is
     * not running; the enabling of a version publishes its drafts with `$with_version`, in its own transaction. A draft
     * the live plan has moved on from is not published until it is rebased.
     */
    public function publish(AppPlanDraft $draft, bool $with_version = false): bool
    {
        return DB::transaction(function () use ($draft, $with_version) {
            $plan = $draft->plan()->lockForUpdate()->firstOrFail();

            if ($draft->targetVersion->version_group_id !== $plan->versionGroup()->id) {
                throw PlanDraftException::notForThisPlan();
            }

            if (! $with_version && $draft->targetVersion->status !== 'active') {
                throw PlanDraftException::notEnabled();
            }

            if ($this->isBehind($draft)) {
                throw PlanDraftException::behind();
            }

            $changed = $this->restore->apply($plan, $draft->snapshot, PlanRevisions::PUBLISH, __('admin.applications.plans.draft_published', ['version' => $draft->targetVersion->name]));
            $draft->delete();

            return $changed;
        });
    }

    private function assertCandidate(AppPlan $plan, AppVersion $version): void
    {
        abort_unless($plan->hasFullSettings(), 404);

        if ($version->version_group_id !== $plan->versionGroup()->id) {
            throw PlanDraftException::notForThisPlan();
        }

        if ($version->status === 'active') {
            throw PlanDraftException::alreadyEnabled();
        }
    }
}
