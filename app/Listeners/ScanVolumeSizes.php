<?php

namespace App\Listeners;

use App\AppInstance;
use App\Jobs\Updates\ScanInstancesForDrift;
use App\Organization;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Looks at an organization's apps when the users that have access to them change, since that is what the
 * storage of an app is partly made of: a volume that follows the quota may then be behind it (VolumeSizes).
 */
class ScanVolumeSizes implements ShouldQueue
{
    public function handle(object $event): void
    {
        $organization = $event->organization ?? null;

        if (! $organization instanceof Organization) {
            return;
        }

        $ids = AppInstance::query()->where('organization_id', $organization->id)->orderBy('id')->pluck('id');

        foreach ($ids->chunk(ScanInstancesForDrift::BATCH) as $chunk) {
            ScanInstancesForDrift::dispatch($chunk->values()->all());
        }
    }
}
