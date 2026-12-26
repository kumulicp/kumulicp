<?php

namespace App\Integrations\Registrars\Spaceship\API;

use App\Exceptions\RegistrarUnavailableException;
use App\Integrations\Registrars\Spaceship\Spaceship;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/**
 * Spaceship allows 25 price requests in 5 seconds in all, and 5 for one TLD or domain in 300 seconds, so what it
 * answers is kept.
 */
class Pricing extends Spaceship
{
    private const TLD_CACHE_HOURS = 24;

    private const DOMAIN_CACHE_SECONDS = 120;

    // After a failed request, how long to go on with the last prices before asking again
    private const OFFLINE_CACHE_KEY = 'registrar.spaceship.offline';

    private const OFFLINE_MINUTES = 5;

    private const PAGE_SIZE = 25;

    public static function isOffline(): bool
    {
        return Cache::has(self::OFFLINE_CACHE_KEY);
    }

    /**
     * One name's prices, which is where a premium domain's are.
     *
     * @return array{priceClass: string, prices: array<string, array>}
     */
    public function domain(string $domain_name): array
    {
        return Cache::remember(
            "registrar.spaceship.prices.domain.$domain_name",
            self::DOMAIN_CACHE_SECONDS,
            fn () => $this->send('GET', $this->domainPath($domain_name, '/pricing'))->json(),
        );
    }

    /**
     * What every name in a TLD that is not premium costs, by operation. When Spaceship can't be reached these are
     * the last ones it gave.
     *
     * @return array<string, array>
     *
     * @throws RegistrarUnavailableException when it can't be reached and never has given any
     */
    public function tld(string $tld): array
    {
        $key = "registrar.spaceship.prices.tld.$tld";

        if (($prices = Cache::get($key)) !== null) {
            return $prices;
        }

        $last = Cache::get("$key.last");

        if (self::isOffline()) {
            return $last ?? throw new RegistrarUnavailableException(__('organization.domain.denied.registrar_unavailable'));
        }

        try {
            $prices = $this->send('GET', '/v1/tlds/'.rawurlencode($tld).'/pricing')->json('prices') ?? [];
        } catch (RegistrarUnavailableException $e) {
            Cache::put(self::OFFLINE_CACHE_KEY, true, now()->addMinutes(self::OFFLINE_MINUTES));

            return $last ?? throw $e;
        }

        Cache::put($key, $prices, now()->addHours(self::TLD_CACHE_HOURS));
        Cache::forever("$key.last", $prices);

        return $prices;
    }

    /**
     * Every TLD Spaceship sells, with its prices.
     *
     * @return array<int, array{tld: string, prices: array<string, array>}>
     */
    public function all(): array
    {
        $items = [];

        do {
            // Keeps a long list under the limit on requests in 5 seconds
            if ($items) {
                Sleep::for(250)->milliseconds();
            }

            $page = $this->send('GET', '/v1/tlds/pricing', ['query' => ['take' => self::PAGE_SIZE, 'skip' => count($items)]])->json();
            $batch = $page['items'] ?? [];
            $items = array_merge($items, $batch);
        } while ($batch && count($items) < ($page['total'] ?? 0));

        return $items;
    }
}
