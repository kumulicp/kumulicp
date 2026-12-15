<?php

namespace App\Support\PlanHistory;

use RuntimeException;

/**
 * Why a draft could not be made, moved or published. The message is for whoever is shown it.
 */
final class PlanDraftException extends RuntimeException
{
    public static function notForThisPlan(): self
    {
        return new self(__('admin.applications.plans.draft_not_for_plan'));
    }

    public static function alreadyEnabled(): self
    {
        return new self(__('admin.applications.plans.draft_version_enabled'));
    }

    public static function exists(): self
    {
        return new self(__('admin.applications.plans.draft_exists'));
    }

    public static function behind(): self
    {
        return new self(__('admin.applications.plans.draft_behind'));
    }

    public static function notEnabled(): self
    {
        return new self(__('admin.applications.plans.draft_version_not_enabled'));
    }
}
