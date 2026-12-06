<?php

namespace App\Mail\Concerns;

use App\Support\Facades\Settings;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Shared by the invoice mailables: attaches the invoice as a PDF, and records
 * a queued mail's final failure instead of leaving it only in failed_jobs.
 *
 * Expects the using class to have a public $invoice (a Cashier invoice).
 */
trait AttachesInvoicePdf
{
    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->renderInvoicePdf(), 'invoice.pdf')
                ->withMime('application/pdf'),
        ];
    }

    /**
     * Render the PDF, refusing to send an attachment-less or empty one.
     */
    protected function renderInvoicePdf(): string
    {
        $pdf = $this->invoice->download([
            'vendor' => Settings::get('invoice_vendor_name'),
            'product' => Settings::get('invoice_vendor_product'),
            'street' => Settings::get('invoice_vendor_street'),
            'location' => Settings::get('invoice_vendor_location'),
            'phone' => Settings::get('invoice_vendor_phone_number'),
            'email' => Settings::get('invoice_vendor_email'),
            'url' => Settings::get('invoice_vendor_url'),
            'vendorVat' => Settings::get('invoice_vendor_vat'),
        ])->getContent();

        if (! is_string($pdf) || $pdf === '') {
            throw new RuntimeException('The invoice PDF rendered empty.');
        }

        return $pdf;
    }

    /**
     * Called by the queue once every attempt has failed.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('Queued invoice email failed permanently.', [
            'mailable' => static::class,
            'invoice_id' => $this->invoice->id ?? null,
            'exception' => $exception,
        ]);
    }
}
