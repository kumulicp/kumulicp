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
    $this->tld->manual_prices = ['register' => 11, 'renew' => 12, 'transfer' => 9, 'restore' => 80];
    $this->tld->save();

    // What the faked Spaceship answers. Tests change these
    $this->operation = 'success';
    $this->expires = '2027-06-01T00:00:00.000Z';
    $this->records = [];
    $this->create_status = 202;

    Http::preventStrayRequests();
    Http::fake(['spaceship.test/*' => function (Request $request) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            str_contains($path, '/v1/contacts') => Http::response(['contactId' => str_repeat('a', 30)]),
            str_contains($path, '/v1/async-operations/') => Http::response(['status' => $this->operation]),
            str_contains($path, '/v1/dns/records/') => $request->method() === 'GET'
                ? Http::response(['items' => $this->records, 'total' => count($this->records)])
                : Http::response(null, 204),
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

function spaceshipDomain(array $attributes = []): OrgDomain
{
    return OrgDomain::factory()->create($attributes + [
        'organization_id' => test()->user->organization->id,
        'name' => 'lollipops.com',
        'type' => 'managed',
        'source' => 'spaceship',
        'status' => 'active',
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

it('sells at the prices entered on the TLD, and never at none', function () {
    $pricing = (new RegistrarInterface)->pricing($this->tld, 'lollipops.com');

    expect($pricing->registrationPrice(3))->toBe(33.0)
        ->and($pricing->renewPrices()[10])->toBe(12.0)
        ->and($pricing->reactivatePrice())->toBe(80.0);

    $this->tld->manual_prices = [];
    expect(fn () => (new RegistrarInterface)->pricing($this->tld, 'lollipops.com')->registrationPrice())
        ->toThrow(DomainRegistrationException::class);
});

it('asks Spaceship about availability once for repeated checks', function () {
    (new RegistrarInterface)->check('lollipops.com');
    $result = (new RegistrarInterface)->check('lollipops.com');

    expect($result['available'])->toBeTrue()
        ->and($result['is_premium_name'])->toBeFalse();
    Http::assertSentCount(1);
});

it('lets an administrator move a TLD to Spaceship by giving it prices', function () {
    $this->actingAs($this->user);
    $tld = Tld::create(['name' => 'net', 'default_driver' => 'namecheap']);

    $this->put("/admin/service/domains/tlds/{$tld->id}", [
        'standard_price' => 0,
        'registration_allowed' => true,
        'registrar' => 'spaceship',
        'prices' => ['register' => '10.50', 'renew' => '12', 'transfer' => null, 'restore' => null],
    ])->assertSessionHasNoErrors();

    $tld->refresh();
    expect($tld->default_driver)->toBe('spaceship')
        ->and($tld->manual_prices)->toEqual(['register' => 10.5, 'renew' => 12])
        ->and((bool) $tld->is_api_registerable)->toBeTrue()
        ->and((bool) $tld->is_api_transferable)->toBeFalse();
});
