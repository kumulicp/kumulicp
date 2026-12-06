<?php

namespace App\Support\Billing;

/**
 * What happened when an invoice was handed to an organization's billing
 * managers: who it reached and who it did not.
 *
 * "Delivered" means the mail was accepted by the mail transport (subscription
 * invoices, sent synchronously) or accepted by the queue (custom invoices).
 * Callers decide whether an invoice counts as sent from this, never from the
 * fact that notifying was attempted.
 */
final class InvoiceDelivery
{
    /**
     * @param  list<string>  $delivered  Addresses the invoice reached.
     * @param  array<string, string>  $failed  Address => reason it could not be sent.
     */
    public function __construct(
        public readonly array $delivered = [],
        public readonly array $failed = [],
    ) {}

    /** Whether there was anyone to send to at all. */
    public function hadRecipients(): bool
    {
        return $this->delivered !== [] || $this->failed !== [];
    }

    /** Whether the invoice reached at least one billing manager. */
    public function wasDelivered(): bool
    {
        return $this->delivered !== [];
    }

    public function hasFailures(): bool
    {
        return $this->failed !== [];
    }
}
