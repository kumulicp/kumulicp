<?php

namespace App\Support;

use App\AppPlan;
use App\Server;

/**
 * The web server an app plan runs its apps on, when the install leaves no real choice: the only one
 * there is, or for a new plan, the default one. An app on a plan with none has nowhere to run.
 *
 * Only web servers are chosen for the plan. Which database or sign-on server it uses is the admin's to say.
 */
class PlanWebServer
{
    /**
     * A new plan runs on the only web server, or else the default one. Does not save it.
     */
    public static function forNewPlan(AppPlan $plan): void
    {
        if (! self::needsOne($plan)) {
            return;
        }

        $server = self::only() ?? Server::where('type', 'web')->where('default_web_server', 1)->first();

        if ($server) {
            $plan->web_server_id = $server->id;
        }
    }

    /**
     * A plan saved without one runs on the only web server, if there is just one. Does not save it.
     */
    public static function fillBlank(AppPlan $plan): bool
    {
        if (! self::needsOne($plan) || ! $server = self::only()) {
            return false;
        }

        $plan->web_server_id = $server->id;

        return true;
    }

    /**
     * The plans that were saved without one, for when there is only one web server to give them: it was
     * just added, or the install had them from before. Their updated time is left as it was, as this is
     * not an edit (a plan nobody has edited is told from one that has by it, see ApplicationReadiness).
     *
     * @return int how many plans changed
     */
    public static function fillAllBlank(): int
    {
        if (! self::only()) {
            return 0;
        }

        $changed = 0;

        foreach (AppPlan::whereNull('web_server_id')->get() as $plan) {
            if (self::fillBlank($plan)) {
                $plan->timestamps = false;
                $plan->save();
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Not a plan that connects to a shared app, which has that app's servers, nor the hidden plan of a
     * shared app, which is given its servers when it is set up.
     */
    private static function needsOne(AppPlan $plan): bool
    {
        return $plan->web_server_id === null
            && ! $plan->getAttribute('hidden')
            && ! $plan->usesSharedApp();
    }

    private static function only(): ?Server
    {
        $servers = Server::where('type', 'web')->limit(2)->get();

        return $servers->count() === 1 ? $servers->first() : null;
    }
}
