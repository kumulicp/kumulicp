<?php

namespace App\Integrations\Registrars\Spaceship\Interfaces;

use App\Contracts\Registrar\RegistrarContract;
use App\Exceptions\DomainRegistrationException;
use App\Exceptions\RegistrarUnavailableException;
use App\Exceptions\Tasks\WaitingException;
use App\Integrations\Registrars\Spaceship\API\AsyncOperations;
use App\Integrations\Registrars\Spaceship\API\Contacts;
use App\Integrations\Registrars\Spaceship\API\Domains;
use App\Integrations\Registrars\Spaceship\API\Pricing;
use App\Integrations\Registrars\Spaceship\Helpers\ContactDetails;
use App\Integrations\Registrars\Spaceship\Helpers\PriceList;
use App\OrgDomain;
use App\Tld;
use Illuminate\Support\Carbon;

class RegistrarInterface implements RegistrarContract
{
    // Legal types CIRA keeps out of WHOIS: individuals
    private const CIRA_PRIVATE = ['CCT', 'RES', 'ABO', 'LGR'];

    private const WAIT_SECONDS = 60;

    /**
     * Returns only once the domain is registered, because the caller goes on to invoice for it. While Spaceship is
     * still working, a WaitingException puts the task back in the queue, and the next run follows the same
     * operation instead of buying the domain again.
     *
     * @throws WaitingException
     * @throws DomainRegistrationException
     */
    public function register(OrgDomain $org_domain, int $years, $extended_attributes = null): object
    {
        $operation = $org_domain->registrar_operation;

        // An earlier request that was never answered: did it register?
        if ($operation && ! $operation['id']) {
            if ($this->isInAccount($org_domain->name)) {
                return $this->registered($org_domain, $years);
            }
            $operation = null;
        }

        $operation_id = $operation['id'] ?? $this->requestRegistration($org_domain, $years, $extended_attributes);

        try {
            $status = (new AsyncOperations)->await($operation_id);
        } catch (DomainRegistrationException $e) {
            // Spaceship no longer knows the operation, so look at the result instead
            $status = $this->isInAccount($org_domain->name) ? AsyncOperations::SUCCESS : AsyncOperations::FAILED;
        }

        if ($status === AsyncOperations::PENDING) {
            throw new WaitingException(__('organization.domain.pending', ['domain' => $org_domain->name]), self::WAIT_SECONDS);
        }

        if ($status !== AsyncOperations::SUCCESS) {
            $org_domain->registrar_operation = null;
            $org_domain->save();

            throw new DomainRegistrationException(__('organization.domain.denied.registration_failed', ['domain' => $org_domain->name]));
        }

        return $this->registered($org_domain, $years);
    }

    public function select(OrgDomain $domain): object
    {
        return new DomainInterface($domain);
    }

    public function list(): array
    {
        return array_map(fn ($domain) => [
            'id' => $domain['name'],
            'name' => $domain['name'],
            'user' => '',
            'created' => $this->date($domain['registrationDate']),
            'expires' => $this->date($domain['expirationDate']),
            'is_expired' => Carbon::parse($domain['expirationDate'])->isPast(),
            'is_locked' => in_array('clientTransferProhibited', $domain['eppStatuses'] ?? []),
            'auto_renew' => $domain['autoRenew'],
            'whois_guard' => ($domain['privacyProtection']['level'] ?? null) === 'high',
            'is_premium' => $domain['isPremium'],
            'is_our_dns' => ($domain['nameservers']['provider'] ?? null) === 'basic',
        ], (new Domains)->list());
    }

    public function info(string $domain_name): array
    {
        $domain = (new Domains)->info($domain_name);

        return [
            'status' => $domain['lifecycleStatus'],
            'id' => $domain['name'],
            'domain_name' => $domain['name'],
            'owner_name' => '',
            'is_owner' => true,
            'is_premium' => $domain['isPremium'],
            'created_date' => $this->date($domain['registrationDate']),
            'expired_date' => $this->date($domain['expirationDate']),
            'whois_guard' => [
                'enabled' => ($domain['privacyProtection']['level'] ?? null) === 'high',
                'id' => null,
                'expired_date' => null,
                'whois_guard_email' => null,
                'forwarded_to' => null,
                'last_auto_email_change_date' => null,
                'auto_email_change_frequency_days' => null,
            ],
        ];
    }

    public function check(string $domain_name): array
    {
        $domain = (new Domains)->check($domain_name);

        if (! in_array($domain['result'], ['available', 'taken'])) {
            throw new DomainRegistrationException(__('organization.domain.denied.cannont_register', ['domain' => $domain_name]));
        }

        $available = $domain['result'] === 'available';
        $quote = $available ? (new Pricing)->domain($domain_name) : [];
        // A premium domain carries its own prices
        $is_premium = ($quote['priceClass'] ?? 'standard') !== 'standard';
        $price = fn (string $operation) => $is_premium ? (float) PriceList::listed($quote['prices'], $operation) : 0.0;

        return [
            'available' => $available,
            'is_premium_name' => $is_premium,
            'ican_fee' => 0.0,
            'premium_registration_price' => $price('register'),
            'premium_renewal_price' => $price('renew'),
            'premium_restore_price' => 0.0,
            'premium_transfer_price' => $price('transfer'),
        ];
    }

    public function pricing(Tld $tld, $domain_name): object
    {
        return new PricingInterface($tld, $domain_name);
    }

    public function tldList(): array
    {
        return collect((new Pricing)->all())
            // What the column holds
            ->filter(fn ($item) => strlen($item['tld']) <= 20)
            ->map(fn ($item) => ['name' => $item['tld']] + self::tldAttributes($item['prices']))
            ->values()
            ->all();
    }

    /**
     * What a TLD can be used for, going by the operations Spaceship has a yearly price for.
     *
     * @param  array<string, array>  $prices
     */
    public static function tldAttributes(array $prices): array
    {
        return [
            'is_api_registerable' => PriceList::listed($prices, 'register') !== null,
            'is_api_renewable' => PriceList::listed($prices, 'renew') !== null,
            'is_api_transferable' => PriceList::listed($prices, 'transfer') !== null,
            'min_register_years' => 1,
            'max_register_years' => PricingInterface::MAX_YEARS,
            'min_renew_years' => 1,
            'max_renew_years' => PricingInterface::MAX_YEARS,
            'min_transfer_years' => 1,
            'max_transfer_years' => 1,
            // Spaceship says none of the rest
            'non_real_time' => false,
            'is_epp_required' => true,
            'is_disable_mod_contact' => false,
            'is_disable_wgallot' => false,
            'type' => null,
            'is_supports_idn' => false,
            'supports_registrar_lock' => true,
            'add_grace_period_days' => null,
            'whois_verification' => false,
            'provider_api_delete' => false,
        ];
    }

    private function requestRegistration(OrgDomain $org_domain, int $years, ?array $extended_attributes): string
    {
        if ($org_domain->status !== 'registering') {
            throw new DomainRegistrationException(__('organization.domain.denied.registration_failed', ['domain' => $org_domain->name]));
        }

        $is_ca = $org_domain->tld->name === 'ca';

        if ($is_ca && ! $extended_attributes) {
            throw new DomainRegistrationException(__('organization.domain.denied.extended_attributes'));
        }

        // The price invoiced for a premium domain is one year's
        if ($org_domain->is_premium && $years > 1) {
            throw new DomainRegistrationException(__('organization.domain.denied.premium_years', ['domain' => $org_domain->name]));
        }

        $contacts = new Contacts;
        $ids = ['registrant' => $contacts->save(ContactDetails::fromDomain($org_domain))];
        $privacy = 'high';

        if ($is_ca) {
            $ids['attributes'] = [$contacts->saveAttributes($extended_attributes)];
            $privacy = in_array($extended_attributes['registrantCiraCategory'], self::CIRA_PRIVATE) ? 'high' : 'public';
        }

        // Recorded before asking, so a request that is never answered is not lost track of
        $org_domain->registrar_operation = ['type' => 'register', 'id' => null];
        $org_domain->save();

        try {
            $operation_id = (new Domains)->register($org_domain->name, $years, $ids, $privacy);
        } catch (RegistrarUnavailableException $e) {
            throw $e;
        } catch (DomainRegistrationException $e) {
            $org_domain->registrar_operation = null;
            $org_domain->save();

            throw $e;
        }

        $org_domain->registrar_operation = ['type' => 'register', 'id' => $operation_id];
        $org_domain->whois_guard_enabled = $privacy === 'high';
        $org_domain->save();

        return $operation_id;
    }

    private function isInAccount(string $domain_name): bool
    {
        try {
            (new Domains)->info($domain_name);
        } catch (RegistrarUnavailableException $e) {
            throw $e;
        } catch (DomainRegistrationException $e) {
            if ($e->getCode() === 404) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    private function registered(OrgDomain $org_domain, int $years): DomainInterface
    {
        $org_domain->registrar_operation = null;
        $org_domain->registered = true;
        $org_domain->status = 'active';
        $org_domain->registered_at = now()->toDateTimeString();
        // Replaced by Spaceship's own date below, when it can be read
        $org_domain->expires_at = now()->addYears($years)->toDateTimeString();
        $org_domain->save();

        $domain = new DomainInterface($org_domain);
        $domain->refreshDates();

        return $domain;
    }

    private function date(string $date): string
    {
        return Carbon::parse($date)->toDateTimeString();
    }
}
