<?php

namespace App\Http\Controllers\Admin\Applications\Plans;

use App\Application;
use App\AppPlan;
use App\AppVersion;
use App\Http\Controllers\Controller;
use App\Support\PlanHistory\PlanDraftException;
use App\Support\PlanHistory\PlanDrafts;
use App\Support\PlanHistory\PlanRevisionDiff;
use App\Support\PlanHistory\PlanSnapshot;
use Illuminate\Http\Request;

/**
 * A plan's draft for its next version (docs/plan-config-drafts-plan.md, section 2): made, pointed at another version,
 * carried over what changed live, published or discarded. Whoever may edit the plan may do all of it.
 */
class Drafts extends Controller
{
    /**
     * What the draft is behind live by, for the box that rebases it: the settings changed both ways, with the live
     * value and the draft's.
     */
    public function show(Application $app, AppPlan $plan, PlanDrafts $drafts, PlanRevisionDiff $diff)
    {
        $this->authorizePlan($app, $plan);
        $draft = $plan->draft()->firstOrFail();

        $conflicts = $drafts->conflicts($draft);
        $rows = $conflicts === [] ? [] : array_values(array_filter(
            $diff->rows($plan, PlanSnapshot::of($plan), $draft->snapshot),
            fn (array $row) => in_array($row['path'], $conflicts, true),
        ));

        return response()->json($drafts->summary($plan) + ['conflicts' => $rows]);
    }

    public function store(Request $request, Application $app, AppPlan $plan, PlanDrafts $drafts)
    {
        $this->authorizePlan($app, $plan);
        $version = $this->version($request, $app);

        try {
            $drafts->create($plan, $version);
        } catch (PlanDraftException $exception) {
            return $this->back($app, $plan)->with('error', $exception->getMessage());
        }

        return $this->back($app, $plan, draft: true)->with('success', __('admin.applications.plans.draft_created', ['version' => $version->name]));
    }

    public function update(Request $request, Application $app, AppPlan $plan, PlanDrafts $drafts)
    {
        $this->authorizePlan($app, $plan);
        $version = $this->version($request, $app);

        try {
            $drafts->retarget($plan->draft()->firstOrFail(), $version);
        } catch (PlanDraftException $exception) {
            return $this->back($app, $plan, draft: true)->with('error', $exception->getMessage());
        }

        return $this->back($app, $plan, draft: true)->with('success', __('admin.applications.plans.draft_retargeted', ['version' => $version->name]));
    }

    public function destroy(Application $app, AppPlan $plan, PlanDrafts $drafts)
    {
        $this->authorizePlan($app, $plan);

        $drafts->discard($plan);

        return $this->back($app, $plan)->with('success', __('admin.applications.plans.draft_discarded'));
    }

    /**
     * Carries the draft onto the plan as it is now. With a conflict left it changes nothing and says which, so the
     * request can be sent again with a side named for each.
     */
    public function rebase(Request $request, Application $app, AppPlan $plan, PlanDrafts $drafts, PlanRevisionDiff $diff)
    {
        $this->authorizePlan($app, $plan);
        $take = $request->validate([
            'take' => ['nullable', 'array'],
            'take.*' => ['in:live,draft'],
        ])['take'] ?? [];

        $draft = $plan->draft()->firstOrFail();
        $conflicts = $drafts->rebase($draft, $take);

        return response()->json(['rebased' => $conflicts === [], 'conflicts' => $conflicts] + $drafts->summary($plan));
    }

    public function publish(Application $app, AppPlan $plan, PlanDrafts $drafts)
    {
        $this->authorizePlan($app, $plan);
        $draft = $plan->draft()->with('targetVersion')->firstOrFail();

        try {
            $drafts->publish($draft);
        } catch (PlanDraftException $exception) {
            return $this->back($app, $plan, draft: true)->with('error', $exception->getMessage());
        }

        return $this->back($app, $plan)->with('success', __('admin.applications.plans.draft_published', ['version' => $draft->targetVersion->name]));
    }

    private function version(Request $request, Application $app): AppVersion
    {
        $validated = $request->validate(['version_id' => ['required', 'integer']]);

        return AppVersion::query()->where('application_id', $app->id)->findOrFail($validated['version_id']);
    }

    private function back(Application $app, AppPlan $plan, bool $draft = false)
    {
        return redirect("/admin/apps/{$app->slug}/plans/{$plan->id}/configurations".($draft ? '?for=draft' : ''));
    }

    private function authorizePlan(Application $app, AppPlan $plan): void
    {
        abort_unless($plan->hasFullSettings() && $plan->application_id === $app->id, 404);
    }
}
