<?php

namespace App\Support\PlanHistory;

use App\AppPlan;
use App\Services\Application\PlanSecretsService;
use Illuminate\Support\Arr;

/**
 * What a plan's history keeps of the plan: its settings, features and servers, as plain data that can be compared.
 *
 * Left out of it are what history must not copy or put back: the plan's secrets, and its prices, which belong to
 * `plan_prices` and to the billing provider (the flat and per-currency price keys settings still carry are only a
 * fallback for it). So reverting a plan never changes what it costs or what it keeps secret.
 */
final class PlanSnapshot
{
    /** The columns whose change is a change of the plan's history */
    public const WATCHED = ['settings', 'features', 'web_server_id', 'database_server_id', 'sso_server_id'];

    private const COMPONENTS = ['base', 'basic', 'standard', 'storage', 'application'];

    private const PRICE_KEYS = ['price', 'price_id', 'prices'];

    /**
     * @return array<string, mixed>
     */
    public static function of(AppPlan $plan): array
    {
        return self::from($plan->settings, $plan->features, [
            'web_server_id' => $plan->web_server_id,
            'database_server_id' => $plan->database_server_id,
            'sso_server_id' => $plan->sso_server_id,
        ]);
    }

    /**
     * The plan as it was before the change that was just saved.
     *
     * @return array<string, mixed>
     */
    public static function before(AppPlan $plan): array
    {
        return self::from($plan->getOriginal('settings'), $plan->getOriginal('features'), [
            'web_server_id' => $plan->getOriginal('web_server_id'),
            'database_server_id' => $plan->getOriginal('database_server_id'),
            'sso_server_id' => $plan->getOriginal('sso_server_id'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $servers
     * @return array<string, mixed>
     */
    public static function from(mixed $settings, mixed $features, array $servers): array
    {
        return self::normalize([
            'settings' => self::settings(is_array($settings) ? $settings : []),
            'features' => $features,
            ...$servers,
        ]);
    }

    /**
     * The settings without the secrets and the prices.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function settings(array $settings): array
    {
        $settings = Arr::except($settings, [PlanSecretsService::SETTING]);

        foreach (self::COMPONENTS as $component) {
            if (is_array($settings[$component] ?? null)) {
                $settings[$component] = Arr::except($settings[$component], self::PRICE_KEYS);
            }
        }

        foreach ((array) ($settings['features'] ?? []) as $name => $feature) {
            if (is_array($feature)) {
                $settings['features'][$name] = Arr::except($feature, self::PRICE_KEYS);
            }
        }

        return $settings;
    }

    /**
     * Restored settings with what the plan keeps out of history put back as it is now: its secrets and its prices.
     *
     * @param  array<string, mixed>  $current  the plan's settings as they are
     * @param  array<string, mixed>  $restored  settings taken from a snapshot
     * @return array<string, mixed>
     */
    public static function withKept(array $current, array $restored): array
    {
        if (array_key_exists(PlanSecretsService::SETTING, $current)) {
            $restored[PlanSecretsService::SETTING] = $current[PlanSecretsService::SETTING];
        }

        foreach (self::COMPONENTS as $component) {
            if ($prices = Arr::only((array) ($current[$component] ?? []), self::PRICE_KEYS)) {
                $restored[$component] = [...(array) ($restored[$component] ?? []), ...$prices];
            }
        }

        foreach ((array) ($restored['features'] ?? []) as $name => $feature) {
            if (is_array($feature) && $prices = Arr::only((array) ($current['features'][$name] ?? []), self::PRICE_KEYS)) {
                $restored['features'][$name] = [...$feature, ...$prices];
            }
        }

        return $restored;
    }

    /**
     * The settings that differ between two snapshots, as dotted paths (a list counts as one value), for showing what
     * a revision changed.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     * @return array<int, string>
     */
    public static function changed(?array $before, array $after): array
    {
        $old = self::leaves($before ?? []);
        $new = self::leaves($after);
        $paths = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $path) {
            if (array_key_exists($path, $old) !== array_key_exists($path, $new) || json_encode($old[$path] ?? null) !== json_encode($new[$path] ?? null)) {
                $paths[] = (string) $path;
            }
        }

        sort($paths);

        return array_slice($paths, 0, 200);
    }

    /**
     * Every value of a snapshot by its dotted path. A map is walked into; a list, an empty map and a plain value are
     * values.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function leaves(array $values, string $prefix = ''): array
    {
        $leaves = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                $leaves += self::leaves($value, $path);
            } else {
                $leaves[$path] = $value;
            }
        }

        return $leaves;
    }

    // What was stored and what is read back must compare equal: a column may be JSON text or already an array, and
    // an object (a model's, say) is its array. Values keep their type: 1 and "1" are different settings.
    private static function normalize(array $snapshot): array
    {
        $snapshot['features'] = is_string($snapshot['features']) ? json_decode($snapshot['features'], true) : $snapshot['features'];

        return json_decode((string) json_encode($snapshot), true);
    }
}
