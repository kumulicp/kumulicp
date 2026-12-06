<?php

namespace App\Support\Billing;

use App\Organization;
use RuntimeException;

/**
 * An invoice had billing managers to go to and reached none of them.
 *
 * Thrown so the failure is loud and the invoice stays unsent: the organization
 * remains due and the next run tries the same invoice again.
 */
class InvoiceNotDelivered extends RuntimeException
{
    public static function for(Organization $organization, $invoice, InvoiceDelivery $delivery): self
    {
        $reasons = collect($delivery->failed)
            ->map(fn (string $reason, string $address) => "{$address}: {$reason}")
            ->implode('; ');

        return new self(sprintf(
            'Invoice %s for organization %s reached no billing manager (%s).',
            $invoice->id ?? '(unknown)',
            $organization->id,
            $reasons,
        ));
    }
}
