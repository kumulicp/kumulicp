<?php

use App\Integrations\Billing\Stripe\StripeGateway;
use App\Organization;
use App\Support\Billing\InvoiceDelivery;
use App\Support\Billing\InvoiceNotDelivered;
use App\Support\Facades\AccountManager;
use Carbon\Carbon;
use Laravel\Cashier\Subscription;

/**
 * StripeGateway::sendInvoices() decides when an invoice counts as sent. These
 * drive it with stand-ins for the organization, its Stripe invoices and the
 * mail step, and assert on where the "last invoiced" checkpoint ends up: it
 * must only move past invoices that really reached a billing manager.
 */
function stripeInvoice(string $id, string $date): object
{
    return new class($id, Carbon::parse($date))
    {
        public function __construct(public string $id, private Carbon $date) {}

        public function date(): Carbon
        {
            return $this->date;
        }
    };
}

/**
 * A real Cashier subscription (the gateway's return type demands one) whose
 * save() is recorded instead of hitting the database. Each save records the
 * checkpoint date it wrote, in $saved.
 */
function trackedSubscription(?string $invoice_sent_at): Subscription
{
    return new class($invoice_sent_at) extends Subscription
    {
        public ArrayObject $saved;

        public function __construct(?string $invoice_sent_at)
        {
            parent::__construct();

            $this->saved = new ArrayObject;
            $this->setAttribute('invoice_sent_at', $invoice_sent_at);
        }

        public function save(array $options = []): bool
        {
            $this->saved[] = Carbon::parse($this->getAttribute('invoice_sent_at'))->toDateString();

            return true;
        }
    };
}

/**
 * @param  array<string, InvoiceDelivery>  $deliveries  Result per invoice id.
 * @param  array<int, object>  $invoices  As Stripe returns them: newest first.
 * @return array{0: StripeGateway, 1: ArrayObject} The gateway and a log of the invoice ids notified, in order.
 */
function gatewayFor(Subscription $subscription, array $invoices, array $deliveries): array
{
    $notified = new ArrayObject;

    $organization = Mockery::mock(Organization::class)->makePartial();
    $organization->id = 42;
    $organization->shouldReceive('subscription')->with('default')->andReturn($subscription);
    $organization->shouldReceive('invoices')->andReturn(collect($invoices));

    $users = Mockery::mock();
    $users->shouldReceive('notifyBillingManagers')->andReturnUsing(function ($invoice) use ($deliveries, $notified) {
        $notified[] = $invoice->id;

        return $deliveries[$invoice->id];
    });
    AccountManager::shouldReceive('users')->andReturn($users);

    return [new StripeGateway($organization), $notified];
}

it('sends invoices oldest first and moves the checkpoint to each delivered invoice', function () {
    $subscription = trackedSubscription('2026-10-01');
    $ok = new InvoiceDelivery(delivered: ['a@example.com']);

    [$gateway, $notified] = gatewayFor(
        $subscription,
        [stripeInvoice('in_dec', '2026-12-01'), stripeInvoice('in_nov', '2026-11-01')],
        ['in_nov' => $ok, 'in_dec' => $ok],
    );

    $gateway->sendInvoices();

    expect($notified->getArrayCopy())->toBe(['in_nov', 'in_dec'])
        ->and($subscription->saved->getArrayCopy())->toBe(['2026-11-01', '2026-12-01']);
});

it('leaves a failed invoice unsent and does not skip past it', function () {
    $subscription = trackedSubscription('2026-10-01');

    [$gateway, $notified] = gatewayFor(
        $subscription,
        [stripeInvoice('in_dec', '2026-12-01'), stripeInvoice('in_nov', '2026-11-01')],
        [
            'in_nov' => new InvoiceDelivery(delivered: ['a@example.com']),
            'in_dec' => new InvoiceDelivery(failed: ['a@example.com' => 'smtp down']),
        ],
    );

    expect(fn () => $gateway->sendInvoices())->toThrow(InvoiceNotDelivered::class, 'in_dec');

    // November went out and is recorded; December is still owed.
    expect($subscription->saved->getArrayCopy())->toBe(['2026-11-01'])
        ->and(Carbon::parse($subscription->invoice_sent_at)->toDateString())->toBe('2026-11-01');
});

it('does not advance the checkpoint when the first invoice fails', function () {
    $subscription = trackedSubscription('2026-10-01');

    [$gateway] = gatewayFor(
        $subscription,
        [stripeInvoice('in_nov', '2026-11-01')],
        ['in_nov' => new InvoiceDelivery(failed: ['a@example.com' => 'PDF rendering failed'])],
    );

    expect(fn () => $gateway->sendInvoices())->toThrow(InvoiceNotDelivered::class);

    expect($subscription->saved->getArrayCopy())->toBe([])
        ->and(Carbon::parse($subscription->invoice_sent_at)->toDateString())->toBe('2026-10-01');
});

it('counts an invoice as sent when at least one billing manager received it', function () {
    $subscription = trackedSubscription('2026-10-01');

    [$gateway] = gatewayFor(
        $subscription,
        [stripeInvoice('in_nov', '2026-11-01')],
        ['in_nov' => new InvoiceDelivery(delivered: ['a@example.com'], failed: ['b@example.com' => 'mailbox full'])],
    );

    $gateway->sendInvoices();

    expect($subscription->saved->getArrayCopy())->toBe(['2026-11-01']);
});

it('keeps the invoice owed, without failing, when there are no billing managers', function () {
    $subscription = trackedSubscription('2026-10-01');

    [$gateway, $notified] = gatewayFor(
        $subscription,
        [stripeInvoice('in_dec', '2026-12-01'), stripeInvoice('in_nov', '2026-11-01')],
        ['in_nov' => new InvoiceDelivery, 'in_dec' => new InvoiceDelivery],
    );

    $gateway->sendInvoices();

    // Stops at the first invoice: nothing is skipped, nothing is recorded as sent.
    expect($notified->getArrayCopy())->toBe(['in_nov'])
        ->and($subscription->saved->getArrayCopy())->toBe([]);
});

it('does nothing for a subscription with no checkpoint', function () {
    $subscription = trackedSubscription(null);

    [$gateway, $notified] = gatewayFor($subscription, [stripeInvoice('in_nov', '2026-11-01')], []);

    $gateway->sendInvoices();

    expect($notified->getArrayCopy())->toBe([])
        ->and($subscription->saved->getArrayCopy())->toBe([]);
});
