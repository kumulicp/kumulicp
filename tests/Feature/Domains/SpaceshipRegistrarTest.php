<?php

use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarOperationPendingException;
use App\Exceptions\Tasks\WaitingException;
use App\Integrations\Registrars\Spaceship\Interfaces\RegistrarInterface;
use App\Integrations\Registrars\Spaceship\Jobs\SyncPendingOperations;
use App\OrgDomain;
use App\Task;
use App\Tld;
use App\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use OffloadProject\Toggle\Facades\Toggle;
use Tests\Support\TestSupports;

beforeEach(function () {
    (new TestSupports)->seed();
    setupBillingDriver('fake');
    Toggle::delete('domain-registrar');
    config(['toggle.flags.domain-registrar' => true]);
    config(['domains.registrars.spaceship.url' => 'https://spaceship.test/api']);
    Cache::flush();
    Sleep::fake();

    $this->user = User::where('username', 'demo')->firstOrFail();

    $this->tld = Tld::create([
        'name' => 'com',
        'default_driver' => 'spaceship',
        'is_api_registerable' => true,
        'is_api_renewable' => true,
        'is_api_transferable' => true,
        'max_renew_years' => 10,
    ]);
    // What the faked Spaceship answers. Tests change these
    $this->operation = 'success';
    $this->expires = '2027-06-01T00:00:00.000Z';
    $this->records = [];
    $this->create_status = 202;
    $this->prices = spaceshipPrices();
    $this->price_class = 'standard';
    $this->price_status = 200;

    Http::preventStrayRequests();
    Http::fake(['spaceship.test/*' => function (Request $request) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            str_contains($path, '/v1/contacts') => Http::response(['contactId' => str_repeat('a', 30)]),
            str_contains($path, '/v1/async-operations/') => Http::response(['status' => $this->operation]),
            str_contains($path, '/v1/dns/records/') => $request->method() === 'GET'
                ? Http::response(['items' => $this->records, 'total' => count($this->records)])
                : Http::response(null, 204),
            str_ends_with($path, '/v1/tlds/pricing') => Http::response([
                'items' => [['tld' => 'com', 'prices' => $this->prices], ['tld' => 'id', 'prices' => spaceshipPrices(transfer: null)]],
                'total' => 2,
            ]),
            str_contains($path, '/v1/tlds/') => Http::response(['tld' => 'com', 'prices' => $this->prices], $this->price_status),
            str_ends_with($path, '/pricing') => Http::response(
                ['domain' => 'lollipops.com', 'priceClass' => $this->price_class, 'prices' => $this->prices],
                $this->price_status,
            ),
            str_ends_with($path, '/available') => Http::response([
                'domain' => 'lollipops.com', 'result' => 'available', 'premiumPricing' => [],
            ]),
            $request->method() === 'POST' => $this->create_status === 202
                ? Http::response(null, 202, ['spaceship-async-operationid' => 'op123'])
                : Http::response(['detail' => 'Not enough funds'], $this->create_status),
            default => Http::response([
                'name' => 'lollipops.com',
                'registrationDate' => '2026-06-01T00:00:00.000Z',
                'expirationDate' => $this->expires,
                'lifecycleStatus' => 'registered',
            ]),
        };
    }]);
});

// Registration is on promotion, which is never what gets charged
function spaceshipPrices(?string $register = '11.00', ?string $renew = '12.00', ?string $transfer = '9.00', string $currency = 'USD'): array
{
    return collect(['register' => $register, 'renew' => $renew, 'transfer' => $transfer])
        ->filter()
        ->map(fn ($regular) => [[
            'period' => ['value' => 1, 'unit' => 'y'],
            'priceInDefaultCurrency' => [
                'finalPrice' => ['amount' => '1.00', 'currency' => $currency],
                'regularPrice' => ['amount' => $regular, 'currency' => $currency],
            ],
        ]])
        ->all();
}

function spaceshipDomain(array $attributes = []): OrgDomain
{
    return OrgDomain::factory()->create($attributes + [
        'organization_id' => test()->user->organization->id,
        'name' => 'lollipops.com',
        'type' => 'managed',
        'source' => 'spaceship',
        'status' => 'active',
        'is_premium' => false,
        'tld_id' => test()->tld->id,
        'first_name' => 'Zoë',
        'last_name' => "O'Brien",
        'address_1' => '4/12 Rue Saint-André',
        'city' => 'Montréal',
        'country' => 'CA',
        'country_phone_code' => '+1',
        'phone' => '(604) 555-0100',
        'expires_at' => '2027-06-01 00:00:00',
    ]);
}

function registrations(): int
{
    return Http::recorded(fn (Request $request) => $request->method() === 'POST')->count();
}

function invoices(): int
{
    return Task::where('action_slug', 'invoice_organization')->count();
}

it('registers a domain once Spaceship says the operation succeeded', function () {
    $domain = spaceshipDomain(['status' => 'registering']);

    (new RegistrarInterface)->register($domain, 1);

    $domain->refresh();
    expect($domain->status)->toBe('active')
        ->and($domain->registered)->toBeTrue()
        ->and($domain->registrar_operation)->toBeNull()
        ->and((string) $domain->expires_at)->toStartWith('2027-06-01');

    // Plain ASCII, and the phone the way Spaceship wants it
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/v1/contacts')
        && $request['firstName'] === 'Zoe'
        && $request['address1'] === '4/12 Rue Saint-Andre'
        && $request['city'] === 'Montreal'
        && $request['phone'] === '+1.6045550100');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request['autoRenew'] === false
        && $request['privacyProtection'] === ['level' => 'high', 'userConsent' => true]);
});

it('waits for a registration that is still pending, without buying it twice', function () {
    $domain = spaceshipDomain(['status' => 'registering']);
    $this->operation = 'pending';

    expect(fn () => (new RegistrarInterface)->register($domain, 1))->toThrow(WaitingException::class);
    expect($domain->refresh()->registrar_operation)->toBe(['type' => 'register', 'id' => 'op123']);
    expect($domain->status)->toBe('registering');

    $this->operation = 'success';
    (new RegistrarInterface)->register($domain, 1);

    expect($domain->refresh()->status)->toBe('active');
    expect(registrations())->toBe(1);
});

it('does not register when Spaceship says the operation failed', function () {
    $domain = spaceshipDomain(['status' => 'registering']);
    $this->operation = 'failed';

    expect(fn () => (new RegistrarInterface)->register($domain, 1))->toThrow(DomainRegistrationException::class);
    expect($domain->refresh()->status)->toBe('registering')
        ->and($domain->registrar_operation)->toBeNull();
});

it('passes on why Spaceship refused a registration', function () {
    $domain = spaceshipDomain(['status' => 'registering']);
    $this->create_status = 422;

    expect(fn () => (new RegistrarInterface)->register($domain, 1))->toThrow(DomainRegistrationException::class, 'Not enough funds');
    expect($domain->refresh()->registrar_operation)->toBeNull();
});

it('renews for the price of the whole term and sends the current expiry date', function () {
    $domain = spaceshipDomain();

    $result = (new RegistrarInterface)->select($domain)->renew(2);

    expect($result)->toBe(['price' => 24.0]);
    expect($domain->refresh()->registrar_operation)->toBeNull();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/renew')
        && $request['years'] === 2
        && $request['currentExpirationDate'] === '2027-06-01T00:00:00.000Z');
});

it('invoices a slow renewal once, when it finishes', function () {
    $domain = spaceshipDomain();
    $this->operation = 'pending';

    expect(fn () => (new RegistrarInterface)->select($domain)->renew(1))->toThrow(RegistrarOperationPendingException::class);
    // Asking again while it is going on buys nothing
    expect(fn () => (new RegistrarInterface)->select($domain->refresh())->renew(1))->toThrow(RegistrarOperationPendingException::class);
    expect(registrations())->toBe(1)
        ->and(invoices())->toBe(0);

    $this->travel(5)->minutes();
    $this->operation = 'success';
    $this->expires = '2028-06-01T00:00:00.000Z';
    (new SyncPendingOperations)();
    (new SyncPendingOperations)();

    expect(invoices())->toBe(1);
    expect((string) $domain->refresh()->expires_at)->toStartWith('2028-06-01');
});

it('publishes the wanted records and removes only the stale custom ones', function () {
    $domain = spaceshipDomain();
    $domain->subdomains()->forceCreate([
        'organization_id' => $this->user->organization->id,
        'host' => 'www',
        'name' => 'www.lollipops.com',
        'type' => 'CNAME',
        'value' => 'target.example.',
        'ttl' => 86400,
        'status' => 'active',
    ]);
    $this->records = [
        ['type' => 'A', 'name' => 'old', 'address' => '203.0.113.5', 'ttl' => 1800, 'group' => ['type' => 'custom']],
        ['type' => 'A', 'name' => '@', 'address' => '203.0.113.9', 'ttl' => 1800, 'group' => ['type' => 'product']],
        ['type' => 'CNAME', 'name' => 'www', 'cname' => 'Target.example', 'ttl' => 1800, 'group' => ['type' => 'custom']],
    ];

    (new RegistrarInterface)->select($domain)->updateDNS();

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && $request->data() === [['type' => 'A', 'name' => 'old', 'address' => '203.0.113.5']]);
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request['items'] === [['type' => 'CNAME', 'name' => 'www', 'cname' => 'target.example', 'ttl' => 3600]]);
});

it('sells a new name at the regular price, the first year and then renewals', function () {
    $pricing = (new RegistrarInterface)->pricing($this->tld, 'lollipops.com');

    expect($pricing->registrationPrice())->toBe(11.0)
        ->and($pricing->registrationPrice(3))->toBe(35.0)
        // The page multiplies a term's entry by its years
        ->and($pricing->registrationPrices()[3] * 3)->toBe(35.0)
        ->and($pricing->renewPrice(3))->toBe(36.0)
        // The renewal options add these up
        ->and($pricing->renewPrices()[10])->toBe(12.0)
        ->and($pricing->transferPrice())->toBe(9.0);
});

it('renews at the TLD price, and keeps the last one while Spaceship is down', function () {
    spaceshipDomain();
    $pricing = fn () => (new RegistrarInterface)->pricing($this->tld, 'lollipops.com');

    expect($pricing()->renewPrice())->toBe(12.0);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/v1/tlds/com/pricing'));

    $this->travel(2)->days();
    $this->price_status = 500;

    expect($pricing()->renewPrice())->toBe(12.0)
        ->and($pricing()->isOffline())->toBeTrue();
});

it('sells a premium domain at its own price, a year at a time', function () {
    $this->price_class = 'premium';
    $this->prices = spaceshipPrices(register: '999.99', renew: '500.00');

    expect((new RegistrarInterface)->check('lollipops.com'))
        ->toMatchArray(['is_premium_name' => true, 'premium_registration_price' => 999.99, 'premium_renewal_price' => 500.0]);
    expect((new RegistrarInterface)->pricing($this->tld, 'lollipops.com')->registrationPrices())->toBe([1 => 999.99]);
});

it('sells nothing without a price it can charge', function (array $prices) {
    $this->prices = $prices;

    expect(fn () => (new RegistrarInterface)->pricing($this->tld, 'lollipops.com')->transferPrice())
        ->toThrow(DomainRegistrationException::class);
})->with([
    'an operation the TLD does not have' => fn () => spaceshipPrices(transfer: null),
    'another currency' => fn () => spaceshipPrices(currency: 'EUR'),
]);

it('does not offer to restore, having no price for it', function () {
    $domain = spaceshipDomain(['status' => 'deactivated', 'transfer_id' => 1]);
    $this->actingAs($this->user);

    expect(Gate::allows('reactivate-domain', $domain))->toBeFalse();
    expect(fn () => (new RegistrarInterface)->select($domain)->reactivate())->toThrow(DomainRegistrationException::class);

    $domain->source = 'namecheap';
    expect(Gate::allows('reactivate-domain', $domain))->toBeTrue();
});

it('asks Spaceship about a name once for repeated checks', function () {
    (new RegistrarInterface)->check('lollipops.com');
    $result = (new RegistrarInterface)->check('lollipops.com');

    expect($result['available'])->toBeTrue()
        ->and($result['is_premium_name'])->toBeFalse();
    // Once for availability, once for its price class
    Http::assertSentCount(2);
});

it('lists the TLDs Spaceship sells, with what each can be used for', function () {
    $tlds = collect((new RegistrarInterface)->tldList())->keyBy('name');

    expect($tlds->keys()->all())->toBe(['com', 'id'])
        ->and($tlds['com']['is_api_transferable'])->toBeTrue()
        ->and($tlds['id']['is_api_transferable'])->toBeFalse()
        ->and($tlds['id']['is_api_registerable'])->toBeTrue();
});

it('lets an administrator move a TLD to Spaceship', function () {
    $this->actingAs($this->user);
    $this->prices = spaceshipPrices(transfer: null);
    $tld = Tld::create(['name' => 'net', 'default_driver' => 'namecheap']);

    $this->put("/admin/service/domains/tlds/{$tld->id}", [
        'standard_price' => 0,
        'registration_allowed' => true,
        'registrar' => 'spaceship',
    ])->assertSessionHasNoErrors();

    $tld->refresh();
    expect($tld->default_driver)->toBe('spaceship')
        ->and((bool) $tld->is_api_registerable)->toBeTrue()
        ->and((bool) $tld->is_api_transferable)->toBeFalse()
        ->and($tld->max_register_years)->toBe(10);
});
