<?php

namespace App\Support\InstanceSettings;

use App\AppPlan;
use App\AppPlanDraft;
use App\Support\PlanHistory\PlanSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * The draft of a plan for its next version. It is read as a plan that is never saved: the live one with the draft's
 * settings, features and servers on it, so everything that reads a plan reads the draft the same way.
 */
final class DraftPlanStore implements PlanSettingsStore
{
    public function __construct(private AppPlanDraft $draft) {}

    public function draft(): AppPlanDraft
    {
        return $this->draft;
    }

    public function plan(): AppPlan
    {
        return $this->copy($this->draft);
    }

    public function write(callable $change): void
    {
        DB::transaction(function () use ($change) {
            $draft = AppPlanDraft::query()->whereKey($this->draft->getKey())->lockForUpdate()->firstOrFail();
            $copy = $this->copy($draft);

            $change($copy);

            $draft->update(['snapshot' => PlanSnapshot::of($copy)]);
            $this->draft = $draft;
        });
    }

    private function copy(AppPlanDraft $draft): AppPlan
    {
        $plan = $draft->plan()->firstOrFail();
        $copy = $plan->replicate();
        $copy->settings = $draft->snapshot['settings'] ?? [];
        $copy->features = $draft->snapshot['features'] ?? null;

        foreach (['web_server_id', 'database_server_id', 'sso_server_id'] as $column) {
            $copy->{$column} = $draft->snapshot[$column] ?? null;
        }

        $copy->setRelation('application', $plan->application);

        return $copy;
    }
}
