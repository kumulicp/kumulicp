<?php

use App\Support\Billing\InvoiceNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * A mailable that records who it was "sent" to, and fails for chosen
 * addresses, so the notifier can be tested without rendering a PDF or talking
 * to a mail server.
 */
class RecordingInvoiceMailable extends Mailable
{
    /** @var array<int, string> */
    public static array $sentTo = [];

    /** @var array<int, string> */
    public static array $failFor = [];

    public function send($mailer)
    {
        $address = $this->to[0]['address'];

        if (in_array($address, self::$failFor, true)) {
            throw new RuntimeException("rejected {$address}");
        }

        self::$sentTo[] = $address;
    }
}

class QueuedInvoiceMailable extends Mailable implements ShouldQueue {}

function invoiceNotifier(): InvoiceNotifier
{
    RecordingInvoiceMailable::$sentTo = [];
    RecordingInvoiceMailable::$failFor = [];

    return new class extends InvoiceNotifier
    {
        protected function mailable(string $type, $invoice, string $description, string $price): Mailable
        {
            return $type === self::SUBSCRIPTION ? new RecordingInvoiceMailable : new QueuedInvoiceMailable;
        }
    };
}

$invoice = (object) ['id' => 'in_test'];

it('sends a subscription invoice to each distinct recipient and ignores blanks', function () use ($invoice) {
    $delivery = invoiceNotifier()->notify(['a@example.com', 'A@example.com', '', null, ' b@example.com '], 'subscription', $invoice);

    expect(RecordingInvoiceMailable::$sentTo)->toBe(['a@example.com', 'b@example.com'])
        ->and($delivery->delivered)->toBe(['a@example.com', 'b@example.com'])
        ->and($delivery->wasDelivered())->toBeTrue()
        ->and($delivery->hasFailures())->toBeFalse();
});

it('keeps sending to the others when one recipient fails, and reports it', function () use ($invoice) {
    $notifier = invoiceNotifier();
    RecordingInvoiceMailable::$failFor = ['bad@example.com'];

    $delivery = $notifier->notify(['bad@example.com', 'ok@example.com'], 'subscription', $invoice);

    expect($delivery->delivered)->toBe(['ok@example.com'])
        ->and($delivery->failed)->toBe(['bad@example.com' => 'rejected bad@example.com'])
        ->and($delivery->wasDelivered())->toBeTrue()
        ->and($delivery->hasFailures())->toBeTrue();
});

it('does not report delivery when every recipient fails', function () use ($invoice) {
    $notifier = invoiceNotifier();
    RecordingInvoiceMailable::$failFor = ['a@example.com', 'b@example.com'];

    $delivery = $notifier->notify(['a@example.com', 'b@example.com'], 'subscription', $invoice);

    expect($delivery->wasDelivered())->toBeFalse()
        ->and($delivery->hadRecipients())->toBeTrue();
});

it('says so when there is nobody to send to', function () use ($invoice) {
    $delivery = invoiceNotifier()->notify([null, ''], 'subscription', $invoice);

    expect($delivery->hadRecipients())->toBeFalse()
        ->and($delivery->wasDelivered())->toBeFalse();
});

it('queues custom invoices, including under the legacy "connection" name', function (string $type) use ($invoice) {
    Mail::fake();

    $delivery = invoiceNotifier()->notify(['a@example.com'], $type, $invoice, 'Setup fee', '1000');

    Mail::assertQueued(QueuedInvoiceMailable::class);
    expect($delivery->delivered)->toBe(['a@example.com']);
})->with(['custom', 'connection']);

it('refuses an unknown notification type instead of silently sending nothing', function () use ($invoice) {
    invoiceNotifier()->notify(['a@example.com'], 'bogus', $invoice);
})->throws(InvalidArgumentException::class);
