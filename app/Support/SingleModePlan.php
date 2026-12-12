<?php

namespace App\Support;

use App\AppPlan;
use App\Plan;
use App\Support\Facades\Application;
use App\Support\Facades\Tenancy;

/**
 * What an app plan always is in a single-organization install, where the admin who sets a plan up is
 * the one who uses it. Whether customers get admin access, may register themselves or can have domains
 * is not a choice there, and neither is which features are on: each is offered when the app is
 * activated (see Account\Discover), so the admin picks them there. None of it can be set on the
 * plan's pages, so the plan is made to match wherever it is made or saved.
 *
 * The one organization's own plan is always the default one: a single-organization install has no
 * plans to choose between.
 */
class SingleModePlan
{
    /**
     * Makes the plan what it has to be, when the install is a single-organization one. Does not save it.
     */
    public static function enforce(AppPlan $plan): void
    {
        if (! Tenancy::isSingle()) {
            return;
        }

        $plan->domain_enabled = true;
        $plan->settings ??= [];

        $settings = [
            'admin_access' => true,
            'self_registration_enabled' => true,
        ];

        // Every feature the app has, whatever the plan said of it; its price and settings are kept
        foreach (array_keys(Application::profileFor($plan)->features()->all()) as $name) {
            $settings["features.{$name}.name"] = $name;
            $settings["features.{$name}.status"] = 'optional';
        }

        $plan->updateSettings($settings);
    }

    /**
     * The same for the plans that already exist, for an install that has just become a single-organization
     * one or has new features. Saves only what changed, and leaves the plan's updated time as it was: a
     * plan nobody has edited is told from one that has by it (see ApplicationReadiness).
     *
     * @return int how many plans changed
     */
    public static function enforceAll(): int
    {
        if (! Tenancy::isSingle()) {
            return 0;
        }

        $changed = self::makeOrganizationPlanDefault() ? 1 : 0;

        foreach (AppPlan::with('application')->get() as $plan) {
            self::enforce($plan);

            if ($plan->isDirty()) {
                $plan->timestamps = false;
                $plan->save();
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * The plan of the one organization is the default of its kind, and no other is. Returns whether
     * anything changed.
     */
    public static function makeOrganizationPlanDefault(): bool
    {
        if (! Tenancy::isSingle()) {
            return false;
        }

        $plan = Tenancy::organization()?->plan;

        if (! $plan) {
            return false;
        }

        $changed = Plan::where('org_type', $plan->org_type)
            ->where('id', '!=', $plan->id)
            ->where('is_default', true)
            ->update(['is_default' => false]) > 0;

        if (! $plan->is_default) {
            $plan->is_default = true;
            $plan->save();
            $changed = true;
        }

        return $changed;
    }
}
