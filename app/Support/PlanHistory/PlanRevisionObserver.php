<?php

namespace App\Support\PlanHistory;

use App\AppPlan;

/** Records a revision when a plan is made and when its settings, features or servers change */
class PlanRevisionObserver
{
    public function __construct(private readonly PlanRevisions $revisions) {}

    public function created(AppPlan $plan): void
    {
        $this->revisions->record($plan, null, PlanRevisions::CREATED);
    }

    public function updated(AppPlan $plan): void
    {
        if ($plan->wasChanged(PlanSnapshot::WATCHED)) {
            $this->revisions->record($plan, PlanSnapshot::before($plan));
        }
    }
}
