<?php

namespace App\Console\Calls;

use App\OrgUserRegistration;

/**
 * Deletes the registrations whose link ran out a while ago. Nothing else removes them: a link that
 * is never opened, or is used once, would stay in the table for good.
 */
class PruneOrgUserRegistrations
{
    public function __invoke(): void
    {
        OrgUserRegistration::pruneExpired((int) config('registration.prune_after_hours'));
    }
}
