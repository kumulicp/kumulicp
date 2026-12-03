<?php

namespace App\Support;

use App\AppInstance;
use Illuminate\Support\Collection;

/**
 * The apps that run in an app's release and have a database of their own, which a move of the app's
 * server looks after along with the app's own (docs/shared-app-move-plan.md, phase 3): the addons, such
 * as a CiviCRM in a WordPress, whose database is on a database server of its own while it is installed
 * in its parent's release and signs in as its parent does.
 *
 * Not the apps shared from a shared app that keep a site and database of their own (ERPNext): those are
 * copied by hand and are still refused (MoveBlockers::CHILD_DATABASES_UNSUPPORTED).
 */
class ChildDatabases
{
    /**
     * @param  array<int, int>|null  $only  Only these children, such as the ones the move was asked for
     * @return Collection<int, AppInstance>
     */
    public static function for(AppInstance $app, ?array $only = null): Collection
    {
        return $app->children()->notDeactivated()
            ->when($only !== null, fn ($query) => $query->whereIn('id', $only))
            ->with('database_server.server')
            ->get()
            ->filter(fn (AppInstance $child) => $child->isAddonChild() && $child->databasename && $child->database_server?->server)
            ->values();
    }
}
