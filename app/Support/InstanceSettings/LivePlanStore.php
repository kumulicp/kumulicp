<?php

namespace App\Support\InstanceSettings;

use App\AppPlan;
use Illuminate\Support\Facades\DB;

/**
 * The live plan: the row customers' apps are on.
 */
final class LivePlanStore implements PlanSettingsStore
{
    public function __construct(private AppPlan $plan) {}

    public function plan(): AppPlan
    {
        return $this->plan;
    }

    public function write(callable $change): void
    {
        DB::transaction(function () use ($change) {
            $stored = AppPlan::query()->whereKey($this->plan->getKey())->lockForUpdate()->first() ?? $this->plan;

            $change($stored);
            $stored->save();
        });

        $this->plan->refresh();
    }
}
