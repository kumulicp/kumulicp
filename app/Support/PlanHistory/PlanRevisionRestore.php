<?php

namespace App\Support\PlanHistory;

use App\AppPlan;
use App\AppPlanRevision;
use App\Server;
use App\Support\InstanceSettings\PlanChartSettings;
use App\Support\InstanceSettings\PlanSettingsForm;
use Illuminate\Support\Arr;

/**
 * Puts the plan back as an earlier revision had it (docs/plan-config-drafts-plan.md, section 5). It is a change like
 * any other: it becomes a revision of its own, so it can be undone the same way. The plan's secrets and prices are
 * not in history, so they stay as they are.
 */
class PlanRevisionRestore
{
    public function __construct(private PlanChartSettings $chart = new PlanChartSettings) {}

    /**
     * What restoring would do: the settings it changes (as the plan is now and as it would be), how many apps are
     * on the plan, and the settings it brings back that the plan's chart does not have.
     *
     * @return array{rows: array<int, array<string, mixed>>, apps: int, absent: array<int, string>}
     */
    public function preview(AppPlan $plan, AppPlanRevision $revision, PlanRevisionDiff $diff): array
    {
        $target = $this->target($plan, $revision->snapshot);

        return [
            'rows' => $diff->rows($plan, PlanSnapshot::of($plan), $target),
            'apps' => PlanSettingsForm::keeping($plan, [])['apps'],
            'absent' => $this->absent($plan, $target),
        ];
    }

    /**
     * Whether the plan changed: it does not when it already is as the revision had it.
     */
    public function restore(AppPlan $plan, AppPlanRevision $revision): bool
    {
        return $this->apply($plan, $revision->snapshot, PlanRevisions::REVERT, __('admin.applications.plans.history_restored', ['plan' => $plan->name, 'number' => $revision->number]));
    }

    /**
     * Writes a snapshot to the live plan as a revision of its own, under the source and note given. Whether the plan
     * changed: it does not when it already is as the snapshot has it.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function apply(AppPlan $plan, array $snapshot, string $source, ?string $note): bool
    {
        $target = $this->target($plan, $snapshot);

        if (PlanSnapshot::changed(PlanSnapshot::of($plan), $target) === []) {
            return false;
        }

        PlanRevisions::as($source, function () use ($plan, $target) {
            $plan->settings = PlanSnapshot::withKept((array) $plan->settings, $target['settings']);
            $plan->features = $target['features'];

            foreach (['web_server_id', 'database_server_id', 'sso_server_id'] as $column) {
                $plan->{$column} = $target[$column];
            }

            $plan->save();
        }, $note);

        return true;
    }

    /**
     * The snapshot, with a server that no longer exists left as the plan has it.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function target(AppPlan $plan, array $snapshot): array
    {
        $target = $snapshot;

        foreach (['web_server_id', 'database_server_id', 'sso_server_id'] as $column) {
            $id = $target[$column] ?? null;

            $target[$column] = $id === null || Server::whereKey($id)->exists() ? $id : $plan->{$column};
        }

        return $target;
    }

    /**
     * @param  array<string, mixed>  $target
     * @return array<int, string>
     */
    private function absent(AppPlan $plan, array $target): array
    {
        $catalog = ($version = $plan->activeVersion()) ? $this->chart->forVersion($version) : null;

        if ($catalog === null) {
            return [];
        }

        $added = array_map('strval', array_keys((array) Arr::get($target, 'settings.additionalConfigs', [])));

        return array_values(array_diff($added, array_column($catalog, 'name')));
    }
}
