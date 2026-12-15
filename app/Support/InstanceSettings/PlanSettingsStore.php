<?php

namespace App\Support\InstanceSettings;

use App\AppPlan;

/**
 * The copy of a plan's settings a form reads and writes: the live plan, or the draft for its next version
 * (docs/plan-config-drafts-plan.md, section 4). The form's validation and casting are the same for both.
 */
interface PlanSettingsStore
{
    /**
     * The plan as this copy has it, to read from. The draft's is not stored, so it is never to be saved.
     */
    public function plan(): AppPlan;

    /**
     * Runs the change on the copy as it is stored now, read again under its lock so that what another request wrote
     * since is not erased, and keeps what it leaves.
     *
     * @param  callable(AppPlan): void  $change
     */
    public function write(callable $change): void;
}
