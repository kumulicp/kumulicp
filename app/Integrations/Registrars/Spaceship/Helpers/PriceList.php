<?php

namespace App\Integrations\Registrars\Spaceship\Helpers;

use Illuminate\Support\Facades\Log;

/**
 * Reads the prices Spaceship gives: for each operation, a list of prices by period.
 */
class PriceList
{
    // What the control panel charges in
    private const CURRENCY = 'USD';

    /**
     * The price listed for an operation over exactly this many years, or null when there is none. It is the price
     * without promotions: those can be used up, and the account is then charged more than the discounted price.
     *
     * @param  array<string, array>  $prices
     */
    public static function listed(array $prices, string $operation, int $years = 1): ?float
    {
        foreach ($prices[$operation] ?? [] as $price) {
            // An operation with no period is priced once
            $period = $price['period'] ?? ['value' => 1, 'unit' => 'y'];

            if ($period['unit'] !== 'y' || $period['value'] !== $years) {
                continue;
            }

            $money = $price['priceInDefaultCurrency']['regularPrice'];

            if ($money['currency'] !== self::CURRENCY) {
                Log::critical("Spaceship gives prices in {$money['currency']}. Set the account's currency to ".self::CURRENCY.'.');

                return null;
            }

            return (float) $money['amount'];
        }

        return null;
    }
}
