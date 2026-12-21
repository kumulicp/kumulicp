<?php

namespace App\Integrations\Registrars\Spaceship\Interfaces;

use App\Contracts\Registrar\RegistrarPricingContract;
use App\Exceptions\DomainRegistrationException;
use App\OrgDomain;
use App\Tld;

/**
 * Spaceship's API has no price list: it only quotes premium domains, when their availability is checked. The
 * prices of everything else are the ones an administrator entered on the TLD (tlds.manual_prices).
 */
class PricingInterface implements RegistrarPricingContract
{
    public const MAX_YEARS = 10;

    private ?array $check = null;

    private OrgDomain|false|null $domain = null;

    public function __construct(private Tld $tld, private string $domain_name) {}

    public function isPremium(): bool
    {
        if ($domain = $this->ownedDomain()) {
            return (bool) $domain->is_premium;
        }

        return $this->check()['is_premium_name'];
    }

    public function premiumPrice(): float
    {
        return (float) $this->check()['premium_registration_price'];
    }

    public function registrationPrice(int $years = 1): float
    {
        return $this->isPremium() ? $this->premiumPrice() * $years : $this->price('register') * $years;
    }

    public function registrationPrices(): array
    {
        // Only the first year of a premium domain is quoted, so it is sold a year at a time
        if ($this->isPremium()) {
            return [1 => $this->premiumPrice()];
        }

        return $this->perYear($this->price('register'), $this->tld->max_register_years);
    }

    public function transferPrice(int $years = 1): float
    {
        $premium = $this->check()['premium_transfer_price'];

        return ($premium > 0 ? $premium : $this->price('transfer')) * $years;
    }

    public function transferPrices(): array
    {
        // A transfer adds one year
        return [1 => $this->transferPrice()];
    }

    public function renewPrice(int $years = 1): float
    {
        return $this->yearlyRenewPrice() * $years;
    }

    public function renewPrices(): array
    {
        return $this->perYear($this->yearlyRenewPrice(), $this->tld->max_renew_years);
    }

    public function reactivatePrice(): float
    {
        $premium = (float) $this->ownedDomain()?->premium_restore_price;

        return $this->ownedDomain()?->is_premium && $premium > 0 ? $premium : $this->price('restore');
    }

    // Prices are stored here, so reading them never depends on Spaceship being up
    public function isOffline(): bool
    {
        return false;
    }

    private function yearlyRenewPrice(): float
    {
        $premium = (float) $this->ownedDomain()?->premium_renewal_price;

        return $this->ownedDomain()?->is_premium && $premium > 0 ? $premium : $this->price('renew');
    }

    private function price(string $kind): float
    {
        $price = (float) ($this->tld->manual_prices[$kind] ?? 0);

        // Never sell at nothing because nobody filled a price in
        if ($price <= 0) {
            throw new DomainRegistrationException(__('organization.domain.denied.price_not_set', ['tld' => $this->tld->name]));
        }

        return $price;
    }

    private function perYear(float $price, ?int $max_years): array
    {
        return array_fill(1, $max_years ?: self::MAX_YEARS, $price);
    }

    // A domain that is already registered (or on its way) carries what it was quoted
    private function ownedDomain(): ?OrgDomain
    {
        $this->domain ??= OrgDomain::where('name', $this->domain_name)->where('status', '!=', 'pending_registration')->first() ?? false;

        return $this->domain ?: null;
    }

    private function check(): array
    {
        return $this->check ??= (new RegistrarInterface)->check($this->domain_name);
    }
}
