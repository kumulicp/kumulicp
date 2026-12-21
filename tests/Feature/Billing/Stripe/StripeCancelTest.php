<?php

use App\Integrations\Billing\Stripe\StripeGateway;
use App\Organization;
use Illuminate\Support\Facades\DB;

/**
 * Insert a Cashier subscription row in the given state. `$ends_at` is a
 * relative offset ('-1 day'), resolved here so datasets don't touch the clock
 * before the app has booted.
 */
function insertCancelTestSubscription(Organization $organization, string $status, ?string $ends_at = null): void
{
    DB::table('subscriptions')->insert([
        'organization_id' => $organization->id,
        'name' => 'default',
        'type' => 'default',
        'stripe_id' => 'sub_cancel_'.$organization->id,
        'stripe_status' => $status,
        'ends_at' => $ends_at ? now()->modify($ends_at) : null,
        'trial_ends_at' => null,
        'created_at' => now()->subDays(60),
        'updated_at' => now(),
    ]);
}

// cancel() is asked for by every update of an organization that has nothing left
// to bill, so each of these has to be left alone rather than cancelled again --
// none of them may reach Stripe or be reported as a cancellation.
it('leaves a subscription that is not running as it is', function (string $status, ?string $ends_at) {
    $organization = Organization::factory()->create();
    insertCancelTestSubscription($organization, $status, $ends_at);

    expect((new StripeGateway($organization))->cancel())->toBeFalse();
})->with([
    'already cancelled, in its grace period' => ['active', '+10 days'],
    'already ended' => ['canceled', '-1 day'],
    'never got going' => ['incomplete_expired', null],
]);

it('has nothing to cancel for an organization without a subscription', function () {
    $organization = Organization::factory()->create();

    expect((new StripeGateway($organization))->cancel())->toBeFalse();
});
