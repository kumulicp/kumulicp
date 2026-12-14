<?php

namespace App\Http\Controllers\Admin\Applications\Plans;

use App\Application;
use App\AppPlan;
use App\AppPlanRevision;
use App\Http\Controllers\Controller;
use App\Support\PlanBreadcrumbs;
use App\Support\PlanHistory\PlanRevisionDiff;
use App\Support\PlanHistory\PlanRevisionRestore;
use App\Support\PlanHistory\PlanSnapshot;
use Illuminate\Http\Request;

/**
 * Every state the plan has been left in (docs/plan-config-drafts-plan.md, section 5): the list, and what each one
 * changed, or what it differs from the plan as it is now.
 */
class History extends Controller
{
    /** The most revisions the page lists; the rest are there for what is older */
    private const LIST = 100;

    public function index(Application $app, AppPlan $plan)
    {
        $this->authorizePlan($app, $plan);

        $latest = (int) $plan->revisions()->max('number');

        return inertia()->render('Admin/Applications/Plans/PlanHistory', [
            'app' => [
                'id' => $app->id,
                'name' => $app->name,
                'slug' => $app->slug,
            ],
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'hidden' => $plan->hidden,
                'full_settings' => $plan->hasFullSettings(),
                'tabs' => $plan->tabs(),
            ],
            'revisions' => $plan->revisions()
                ->reorder('number', 'desc')
                ->with('user:id,name')
                ->limit(self::LIST)
                ->get()
                ->map(fn (AppPlanRevision $revision) => [
                    'id' => $revision->id,
                    'number' => $revision->number,
                    'source' => $revision->source,
                    'user' => $revision->user?->name,
                    'note' => $revision->note,
                    'created_at' => $revision->created_at?->toIso8601String(),
                    'changed_count' => count($revision->changed ?? []),
                    'current' => $revision->number === $latest,
                ])
                ->values(),
            'breadcrumbs' => PlanBreadcrumbs::for($app, $plan),
        ]);
    }

    /**
     * What one revision changed, from the one before it, or with `against=current` what it differs from the plan
     * as it is now.
     */
    public function show(Request $request, Application $app, AppPlan $plan, AppPlanRevision $revision, PlanRevisionDiff $diff)
    {
        $this->authorizePlan($app, $plan);
        abort_unless($revision->app_plan_id === $plan->id, 404);

        if ($request->query('against') === 'current') {
            return response()->json(['rows' => $diff->rows($plan, $revision->snapshot, PlanSnapshot::of($plan))]);
        }

        $previous = $plan->revisions()->where('number', '<', $revision->number)->reorder('number', 'desc')->first();

        // The first state has nothing before it to differ from
        return response()->json(['rows' => $previous ? $diff->rows($plan, $previous->snapshot, $revision->snapshot) : []]);
    }

    // What putting the plan back as a revision had it would change, for the box that asks first
    public function restorePreview(Application $app, AppPlan $plan, AppPlanRevision $revision, PlanRevisionRestore $restore, PlanRevisionDiff $diff)
    {
        $this->authorizePlan($app, $plan);
        abort_unless($revision->app_plan_id === $plan->id, 404);

        return response()->json($restore->preview($plan, $revision, $diff));
    }

    public function restore(Application $app, AppPlan $plan, AppPlanRevision $revision, PlanRevisionRestore $restore)
    {
        $this->authorizePlan($app, $plan);
        abort_unless($revision->app_plan_id === $plan->id, 404);

        $message = $restore->restore($plan, $revision) ? 'history_restored' : 'history_unchanged';

        return redirect("/admin/apps/{$app->slug}/plans/{$plan->id}/history")
            ->with('success', __("admin.applications.plans.{$message}", ['plan' => $plan->name, 'number' => $revision->number]));
    }

    private function authorizePlan(Application $app, AppPlan $plan): void
    {
        abort_unless($plan->hasFullSettings() && $plan->application_id === $app->id, 404);
    }
}
