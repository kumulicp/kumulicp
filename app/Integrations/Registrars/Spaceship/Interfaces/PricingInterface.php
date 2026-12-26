<?php

namespace App\Integrations\Registrars\Spaceship\Interfaces;

use App\Contracts\Registrar\RegistrarPricingContract;
use App\Exceptions\DomainRegistrationException;
use App\Integrations\Registrars\Spaceship\API\Pricing;
use App\Integrations\Registrars\Spaceship\Helpers\PriceList;
use App\OrgDomain;
use App\Tld;

/**
 * Prices come from Spaceship's pricing API: the TLD's for a domain the organization already has, and the name's
 * own for a premium domain or one that is not registered yet.
 */
class PricingInterface implements RegistrarPricingContract
{
    public const MAX_YEARS = 10;

    private OrgDomain|false|null $domain = null;

    public function __construct(private Tld $tld, private string $domain_name) {}

    public function isPremium(): bool
    {
        if ($domain = $this->ownedDomain()) {
            return (bool) $domain->is_premium;
        }

        return $this->quote()['priceClass'] !== 'standard';
    }

    public function premiumPrice(): float
    {
        return $this->isPremium() ? $this->price('register') : 0.0;
    }

    public function registrationPrice(int $years = 1): float
    {
        return $this->termPrice('register', $years);
    }

    public function registrationPrices(): array
    {
        // Only one year of a premium domain is sold at a time
        if ($this->isPremium()) {
            return [1 => $this->price('register')];
        }

        // The registration page multiplies a term's entry by its years, so each is that term's yearly average
        return collect(range(1, $this->tld->max_register_years ?: self::MAX_YEARS))
            ->mapWithKeys(fn ($years) => [$years => $this->termPrice('register', $years) / $years])
            ->all();
    }

    public function transferPrice(int $years = 1): float
    {
        return $this->price('transfer') * $years;
    }

    public function transferPrices(): array
    {
        // A transfer adds one year
        return [1 => $this->transferPrice()];
    }

    public function renewPrice(int $years = 1): float
    {
        return $this->termPrice('renew', $years);
    }

    public function renewPrices(): array
    {
        // The renewal options add the entries up, so each is what one more year adds to the term
        return collect(range(1, $this->tld->max_renew_years ?: self::MAX_YEARS))
            ->mapWithKeys(fn ($years) => [
                $years => round($this->termPrice('renew', $years) - ($years > 1 ? $this->termPrice('renew', $years - 1) : 0), 4),
            ])
            ->all();
    }

    // Spaceship's API gives no restore price, so there is nothing to invoice
    public function reactivatePrice(): float
    {
        throw new DomainRegistrationException(__('organization.domain.denied.restore_unavailable', ['domain' => $this->domain_name]));
    }

    public function isOffline(): bool
    {
        return Pricing::isOffline();
    }

    // The price listed for the whole term, or else the first year followed by renewals
    private function termPrice(string $operation, int $years): float
    {
        return PriceList::listed($this->prices(), $operation, $years)
            ?? $this->price($operation) + ($years - 1) * $this->price('renew');
    }

    // One year's price
    private function price(string $operation): float
    {
        // Missing when the TLD doesn't support it, or while Spaceship has it paused
        return PriceList::listed($this->prices(), $operation)
            ?? throw new DomainRegistrationException(__('organization.domain.denied.price_unavailable', ['domain' => $this->domain_name]));
    }

    private function prices(): array
    {
        $domain = $this->ownedDomain();

        return $domain && ! $domain->is_premium
            ? (new Pricing)->tld($this->tld->name)
            : $this->quote()['prices'];
    }

    private function quote(): array
    {
        return (new Pricing)->domain($this->domain_name);
    }

    // A domain that is already registered, or on its way
    private function ownedDomain(): ?OrgDomain
    {
        $this->domain ??= OrgDomain::where('name', $this->domain_name)->where('status', '!=', 'pending_registration')->first() ?? false;

        return $this->domain ?: null;
    }
}
