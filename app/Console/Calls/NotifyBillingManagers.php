<?php

namespace App\Console\Calls;

use App\Support\Facades\Billing;
use App\Support\Facades\Organization;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class NotifyBillingManagers
{
    /**
     * Send each due organization its new invoices.
     *
     * One organization failing must never stop the ones after it, so each is
     * isolated and the failures are raised together once everyone has had a
     * turn. That keeps the scheduled task visibly failed while the healthy
     * organizations still get their invoices.
     *
     * @throws RuntimeException When any organization could not be processed.
     */
    public function __invoke()
    {
        $organizations = \App\Organization::with('subscriptions')
            ->whereRelation('subscriptions', 'stripe_status', '!=', 'canceled')
            ->whereRelation('subscriptions', 'invoice_sent_at', '<', now()->subDays(20))
            ->where('status', '!=', 'deactivated')
            ->get();

        $failed = [];

        foreach ($organizations as $organization) {
            try {
                Organization::setOrganization($organization);

                // Skip this organization only; `return` here used to abort the
                // whole run, so one non-billable org starved every org after it.
                if (! Billing::isBillable()) {
                    continue;
                }

                Billing::sendInvoices();
            } catch (Throwable $e) {
                $failed[] = $organization->id;

                Log::error('Could not send invoices for an organization; it stays due and will be retried.', [
                    'organization_id' => $organization->id,
                    'exception' => $e,
                ]);
            }
        }

        if ($failed !== []) {
            throw new RuntimeException(sprintf(
                'Invoice notification failed for %d organization(s): %s. See the log for each cause.',
                count($failed),
                implode(', ', $failed),
            ));
        }
    }
}
