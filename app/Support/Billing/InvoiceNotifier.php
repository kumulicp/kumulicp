<?php

namespace App\Support\Billing;

use App\Mail\CustomInvoice;
use App\Mail\SubscriptionBilling;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

/**
 * Mails an invoice to a list of billing managers and reports, per recipient,
 * whether that worked.
 *
 * Subscription invoices are sent synchronously on purpose. The PDF is rendered
 * while the mail is sent, so a rendering or transport failure surfaces here, to
 * the code that decides whether the invoice counts as sent, instead of inside
 * a queue worker where nobody is waiting for the result. A failure for one
 * recipient never stops the others.
 *
 * Custom (one-off) invoices stay queued; they are sent right after a charge is
 * made and must not make the caller fail or repeat the charge.
 */
class InvoiceNotifier
{
    public const SUBSCRIPTION = 'subscription';

    public const CUSTOM = 'custom';

    /** Older callers used 'connection' for what is now 'custom'. */
    private const ALIASES = ['connection' => self::CUSTOM];

    /**
     * @param  iterable<int, string|null>  $recipients  Email addresses; blanks and duplicates are ignored.
     * @param  object  $invoice  A Cashier invoice.
     *
     * @throws InvalidArgumentException For an unknown $type. That is a coding error and must not be swallowed.
     */
    public function notify(iterable $recipients, string $type, $invoice, ?string $description = '', ?string $price = ''): InvoiceDelivery
    {
        $type = self::ALIASES[$type] ?? $type;

        $queued = match ($type) {
            self::SUBSCRIPTION => false,
            self::CUSTOM => true,
            default => throw new InvalidArgumentException("Unknown invoice notification type [{$type}]."),
        };

        $addresses = [];
        foreach ($recipients as $address) {
            if (is_string($address) && trim($address) !== '') {
                // Addresses are case-insensitive: keep the first spelling seen and drop repeats.
                $addresses[strtolower(trim($address))] ??= trim($address);
            }
        }

        $delivered = [];
        $failed = [];

        foreach ($addresses as $address) {
            try {
                $mailable = $this->mailable($type, $invoice, (string) $description, (string) $price);

                $queued
                    ? Mail::to($address)->send($mailable)
                    : Mail::to($address)->sendNow($mailable);

                $delivered[] = $address;
            } catch (Throwable $e) {
                $failed[$address] = $e->getMessage();

                Log::error('Invoice email could not be sent.', [
                    'type' => $type,
                    'recipient' => $address,
                    'invoice_id' => $invoice->id ?? null,
                    'exception' => $e,
                ]);
            }
        }

        return new InvoiceDelivery($delivered, $failed);
    }

    protected function mailable(string $type, $invoice, string $description, string $price): Mailable
    {
        return $type === self::SUBSCRIPTION
            ? new SubscriptionBilling($invoice)
            : new CustomInvoice($invoice, $description, $price);
    }
}
