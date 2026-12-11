<?php

use App\Exceptions\DomainRegistrationException;
use App\Integrations\Registrars\Namecheap\Interfaces\RegistrarInterface;
use App\OrgDomain;
use App\Tld;
use App\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\TestSupports;

beforeEach(function () {
    (new TestSupports)->seed();
    $organization = User::where('username', 'demo')->firstOrFail()->organization;

    config(['domains.registrars.namecheap.url' => 'https://api.sandbox.namecheap.test/xml.response']);

    $tld = Tld::create([
        'name' => 'com',
        'default_driver' => 'namecheap',
        'is_api_registerable' => true,
        'is_api_renewable' => true,
        'is_api_transferable' => true,
    ]);

    // Fresh prices, so nothing asks Namecheap for them. Every year costs the same
    $prices = json_encode([1 => 10.0, 2 => 10.0, 3 => 10.0]);
    DB::table('tlds')->where('id', $tld->id)->update([
        'register_price' => 10, 'register_prices' => $prices,
        'transfer_price' => 10, 'transfer_prices' => $prices,
        'renew_price' => 10, 'renew_prices' => $prices,
        'reactivate_price' => 80,
        'updated_at' => now(),
    ]);

    $this->domain = OrgDomain::factory()->create([
        'organization_id' => $organization->id,
        'name' => 'lolipops.com',
        'type' => 'managed',
        'source' => 'namecheap',
        'status' => 'active',
        'tld_id' => $tld->id,
        'expires_at' => '2027-01-01 00:00:00',
    ]);

    $this->interface = (new RegistrarInterface)->select($this->domain);
});

function renewalXml(string $status, string $body): string
{
    return '<?xml version="1.0" encoding="UTF-8"?>'
        .'<ApiResponse xmlns="http://api.namecheap.com/xml.response" Status="'.$status.'">'
        .($status === 'OK' ? '<Errors />' : '')
        .$body
        .'<Server>TEST</Server></ApiResponse>';
}

function fakeRenewal(string $command, string $response): void
{
    Http::fake(fn (Request $request) => $request['Command'] === $command
        ? Http::response($response)
        : Http::response(renewalXml('ERROR', '<Errors><Error Number="1">unexpected call</Error></Errors>')));
}

it('renews for the price of the whole term, once, and moves the expiry', function () {
    fakeRenewal('namecheap.domains.renew', renewalXml(
        'OK',
        '<CommandResponse Type="namecheap.domains.renew"><DomainRenewResult DomainName="lolipops.com" DomainID="1" Renew="true" OrderID="2" TransactionID="3" ChargedAmount="20.00"><DomainDetails><ExpiredDate>01/01/2029 12:00:00 AM</ExpiredDate><NumYears>2</NumYears></DomainDetails></DomainRenewResult></CommandResponse>',
    ));

    $result = $this->interface->renew(2);

    // Two years at 10 is 20: the total, not the total times the years again
    expect($result)->toBe(['price' => 20.0]);
    expect(substr((string) $this->domain->refresh()->expires_at, 0, 4))->toBe('2029');
});

it('throws Namecheap\'s error, and does not move the expiry, when the renewal is refused', function () {
    fakeRenewal('namecheap.domains.renew', renewalXml(
        'ERROR',
        '<Errors><Error Number="2019166">Domain not found</Error></Errors>',
    ));

    expect(fn () => $this->interface->renew(1))->toThrow(DomainRegistrationException::class, 'Domain not found');

    expect(substr((string) $this->domain->refresh()->expires_at, 0, 10))->toBe('2027-01-01');
});

it('throws when Namecheap answers without renewing', function () {
    fakeRenewal('namecheap.domains.renew', renewalXml(
        'OK',
        '<CommandResponse Type="namecheap.domains.renew"><DomainRenewResult DomainName="lolipops.com" DomainID="1" Renew="false" OrderID="0" TransactionID="0" ChargedAmount="0"><DomainDetails><ExpiredDate>01/01/2027 12:00:00 AM</ExpiredDate><NumYears>0</NumYears></DomainDetails></DomainRenewResult></CommandResponse>',
    ));

    expect(fn () => $this->interface->renew(1))->toThrow(DomainRegistrationException::class, 'lolipops.com could not be renewed');
});

it('lets a connection failure through, which the pages show as the registrar being unavailable', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Resolving timed out'));

    expect(fn () => $this->interface->renew(1))->toThrow(ConnectionException::class);
});

it('reactivates for the reactivation price', function () {
    fakeRenewal('namecheap.domains.reactivate', renewalXml(
        'OK',
        '<CommandResponse Type="namecheap.domains.reactivate"><DomainReactivateResult Domain="lolipops.com" IsSuccess="true" ChargedAmount="80.00" OrderID="2" TransactionID="3" /></CommandResponse>',
    ));

    expect($this->interface->reactivate())->toBe(['price' => 80.0]);
});

it('throws when the reactivation is refused, so nothing is invoiced for it', function () {
    fakeRenewal('namecheap.domains.reactivate', renewalXml(
        'ERROR',
        '<Errors><Error Number="2019166">Domain not found</Error></Errors>',
    ));

    expect(fn () => $this->interface->reactivate())->toThrow(DomainRegistrationException::class, 'Domain not found');
});

it('throws when Namecheap answers without reactivating', function () {
    fakeRenewal('namecheap.domains.reactivate', renewalXml(
        'OK',
        '<CommandResponse Type="namecheap.domains.reactivate"><DomainReactivateResult Domain="lolipops.com" IsSuccess="false" ChargedAmount="0" OrderID="0" TransactionID="0" /></CommandResponse>',
    ));

    expect(fn () => $this->interface->reactivate())->toThrow(DomainRegistrationException::class, 'could not be reactivated');
});
