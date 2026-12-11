<?php

namespace App\Integrations\Registrars\Namecheap\Interfaces;

use App\Contracts\Registrar\RegistrarDomainContract;
use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarUnavailableException;
use App\Integrations\Registrars\Namecheap\API\Domains;
use App\Integrations\Registrars\Namecheap\API\DomainsDns;
use App\Integrations\Registrars\Namecheap\API\DomainsTransfer;
use App\Integrations\Registrars\Namecheap\Helpers\DnsHosts;
use App\Integrations\Registrars\Namecheap\Namecheap;
use App\Support\Domains\DomainManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class DomainInterface extends DomainManager implements RegistrarDomainContract
{
    public function info(): array
    {
        $domain = (new Domains($this->domain->organization))->info($this->domain->name);

        return [
            'status' => $domain['Status'],
            'id' => $domain['ID'],
            'domain_name' => $domain['DomainName'],
            'owner_name' => $domain['OwnerName'],
            'is_owner' => $domain['IsOwner'] == 'true',
            'is_premium' => $domain['IsPremium'] == 'true',
            'created_date' => $domain['CreatedDate'],
            'expired_date' => $domain['ExpiredDate'],
            'whois_guard' => [
                'enabled' => $domain['Whoisguard']['Enabled'],
                'id' => $domain['Whoisguard']['ID'],
                'expired_date' => $domain['Whoisguard']['ExpiredDate'],
                'whois_guard_email' => $domain['Whoisguard']['WhoisGuardEmail'],
                'forwarded_to' => $domain['Whoisguard']['ForwardedTo'],
                'last_auto_email_change_date' => $domain['Whoisguard']['LastAutoEmailChangeDate'],
                'auto_email_change_frequency_days' => $domain['Whoisguard']['AutoEmailChangeFrequencyDays'],
            ],
        ];
    }

    public function transfer(string $epp_code): void
    {
        $domains_transfer = new DomainsTransfer($this->domain->organization);
        $response = $domains_transfer->create($this->domain->name, $epp_code);
        if ($domains_transfer->hasError()) {
            throw new \Exception($domains_transfer->error());
        }

        if (array_key_exists('Transfer', $response) && $response['Transfer'] == true) {
            $this->domain->transfer_id = $response['TransferID'];
            $this->domain->transaction_id = $response['TransactionID'];
            $this->domain->order_id = $response['OrderID'];
            $this->domain->charged_amount = $response['ChargedAmount'];
            $this->domain->status = 'transferring';
            $this->domain->save();
        }
    }

    public function renew(int $years): array
    {
        // What it costs is worked out before anything is charged to the registrar, and is the total for the term
        $price = $this->pricing()->renewPrice($years);

        $domains = new Domains($this->domain->organization);
        $renew = $domains->renew($this->domain, $years);

        // The caller invoices what is returned, so a renewal the registrar did not do has to stop here
        $this->ensureDone($domains, (bool) Arr::get($renew ?? [], 'Renew', false), 'renewal_failed');

        $this->domain->expires_at = $renew['ExpiredDate'];
        $this->domain->save();

        return [
            'price' => $price,
        ];
    }

    public function maxRenewalYears(): int
    {
        $max_years = count($this->pricing()->renewPrices());

        $expires = Carbon::parse($this->domain->expires_at);

        return (int) ($max_years - $expires->diffInYears(Carbon::now()));
    }

    public function reactivate(): array
    {
        $price = $this->pricing()->reactivatePrice();

        $domains = new Domains($this->domain->organization);
        $reactivate = $domains->reactivate($this->domain->name);

        $this->ensureDone($domains, (bool) Arr::get($reactivate ?? [], 'IsSuccess', false), 'reactivation_failed');

        return [
            'price' => $price,
        ];
    }

    /**
     * Throws unless Namecheap did what was asked: an error it answered with, or an answer that says it did not.
     * Nothing is invoiced for a call that throws.
     *
     * @throws RegistrarUnavailableException when Namecheap could not be reached
     * @throws DomainRegistrationException when it refused
     */
    private function ensureDone(Domains $domains, bool $done, string $failed): void
    {
        if ($domains->hasError()) {
            if ($domains->errorCode() === Namecheap::CONNECTION_ERROR) {
                throw new RegistrarUnavailableException(__('organization.domain.denied.registrar_unavailable'));
            }

            throw new DomainRegistrationException($domains->error() ?: __("organization.domain.denied.$failed", ['domain' => $this->domain->name]));
        }

        if (! $done) {
            throw new DomainRegistrationException(__("organization.domain.denied.$failed", ['domain' => $this->domain->name]));
        }
    }

    public function updateDNS(): void
    {
        $dns = new DomainsDns($this->domain->organization);
        $dns_response = $dns->setHosts($this->domain);

        if ($dns->hasError() || ! Arr::get($dns_response, 'IsSuccess', false)) {
            throw new \Exception($dns->error());
        }
    }

    public function hasDnsRecords(): bool
    {
        return (new DnsHosts($this->domain))->hasRecords();
    }

    public function pricing()
    {
        return new PricingInterface($this->domain->tld, $this->domain->name);
    }

    public function extendedAttributes(array $attributes): ?array
    {
        $extended_attributes = new DomainExtendedAttributes($this->domain);

        return $extended_attributes->get($attributes);
    }
}
