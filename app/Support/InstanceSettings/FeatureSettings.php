<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\AppPlan;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * The settings a feature lets an admin give it, in one shape for both pages (docs/app-plan-settings-plan.md, Slice 4):
 * the instance page's override of a feature and the plan's page for it. A feature declares them in `admin_settings()`,
 * as a map by name or as a list of entries that carry their name, with the type as an input's (`text`, `password`) or
 * as a configuration's (`string`, `int`, `bool`). Each comes out with a name, label, type and whether it is a secret,
 * the same keys a configuration's definition has, so the same input shows it.
 *
 * It also says which apps on a plan have an override of a feature, as PlanSettingsForm says which keep a value.
 */
final class FeatureSettings
{
    /**
     * @param  array<int|string, mixed>  $raw
     * @return array<string, array<string, mixed>> by name
     */
    public static function schema(array $raw): array
    {
        $schema = [];

        foreach ($raw as $key => $setting) {
            $setting = (array) $setting;
            $name = (string) ($setting['name'] ?? (is_string($key) ? $key : ''));

            if ($name === '') {
                continue;
            }

            $secret = (bool) ($setting['secret'] ?? false) || ($setting['input_type'] ?? null) === 'password' || ($setting['type'] ?? null) === 'password';

            $schema[$name] = array_merge($setting, [
                'name' => $name,
                'label' => $setting['label'] ?? Str::headline($name),
                'type' => $secret ? 'password' : (in_array($setting['type'] ?? null, ['bool', 'int'], true) ? $setting['type'] : 'string'),
                'secret' => $secret,
            ]);
        }

        return $schema;
    }

    /**
     * How many apps are on the plan, and for each feature how many have an override of it.
     *
     * @return array{apps: int, own: array<string, int>}
     */
    public static function overriding(AppPlan $plan): array
    {
        $apps = 0;
        $own = [];

        self::appsOn($plan)->each(function (AppInstance $app_instance) use (&$apps, &$own) {
            $apps++;

            foreach (self::overridden($app_instance) as $name) {
                $own[$name] = ($own[$name] ?? 0) + 1;
            }
        });

        ksort($own);

        return ['apps' => $apps, 'own' => $own];
    }

    /**
     * The apps on the plan that have an override of one feature, and the status it gives them.
     *
     * @return array<int, array{id: int, organization_id: int, label: string, kind: string}>
     */
    public static function instances(AppPlan $plan, string $name): array
    {
        $found = [];

        self::appsOn($plan)->each(function (AppInstance $app_instance) use ($name, &$found) {
            if (in_array($name, self::overridden($app_instance), true)) {
                $found[] = ['id' => $app_instance->id, 'organization_id' => $app_instance->organization_id, 'label' => (string) $app_instance->label, 'kind' => 'feature'];
            }
        });

        return $found;
    }

    /**
     * @return array<int, string>
     */
    private static function overridden(AppInstance $app_instance): array
    {
        $names = [];

        foreach ((array) Arr::get((array) $app_instance->settings, 'features', []) as $name => $stored) {
            if (is_array($stored) && ($stored['override'] ?? false) === true) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /**
     * @return \Illuminate\Support\LazyCollection<int, AppInstance>
     */
    private static function appsOn(AppPlan $plan)
    {
        return AppInstance::query()->where('plan_id', $plan->id)->where('status', '!=', AppInstance::STATUS_EXAMPLE)->lazyById();
    }
}
