<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\Support\Facades\Application;

/**
 * The configurations of an app that the customer may change on their page (docs/instance-settings-plan.md, Slice 5):
 * the ones a profile says are personalized (a plugin's timezone and currency, say). What they choose is the instance's
 * own value, `configurations.<name>`, under the admin's override and over the plan's.
 *
 * What the page shows is what the app has, which is the admin's override when there is one (and it says it is the
 * admin's, and is not the customer's to change), and not a copy of the plan's. What they save is what they chose: a
 * value they left as it was is not written, since writing it would record the plan's value as the customer's, and a
 * later change of the plan would not reach them.
 */
final class CustomerSettings
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function fields(AppInstance $app_instance): array
    {
        $fields = [];

        foreach (self::declared($app_instance) as $name => $definition) {
            $setting = SettingValue::for($app_instance, $name);
            $type = $definition['type'];
            $pinned = $setting->layers[SettingValue::PIN] !== null;
            // What they would have if they held no value of their own
            $without = $setting->layers[SettingValue::PLAN] ?? $setting->layers[SettingValue::PROFILE];
            $withoutLayer = $setting->layers[SettingValue::PLAN] !== null ? SettingValue::PLAN : SettingValue::PROFILE;

            $fields[] = [
                'name' => $name,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'type' => $type,
                'options' => $definition['options'],
                'value' => self::shown($type, $setting->value),
                // An admin overrode it for this app: it is not the customer's to change
                'locked' => $pinned,
                // They chose it, and can go back to what the plan gives. What was fixed at activation is not a choice
                'chosen' => ! $pinned && ! $setting->persistent && $setting->layers[SettingValue::INSTANCE] !== null,
                'default' => self::shown($type, $setting->shown($withoutLayer, $without['value'] ?? null)),
            ];
        }

        return $fields;
    }

    /**
     * Writes what the customer chose, and takes off what they gave back. A name that is not one they may change, one an
     * admin overrode, and a value that is what they already have are left alone.
     *
     * @param  array<string, mixed>  $values  by name, as the page posts them: all of them
     * @param  array<int, string>  $resets  names whose choice is given back
     */
    public static function apply(AppInstance $app_instance, array $values, array $resets = []): void
    {
        $declared = self::declared($app_instance);
        $set = [];
        $forget = [];

        foreach ($values as $name => $value) {
            $name = (string) $name;

            if (! isset($declared[$name])) {
                continue;
            }

            $definition = $declared[$name];
            $setting = SettingValue::for($app_instance, $name);

            if ($setting->layers[SettingValue::PIN] !== null) {
                continue;
            }

            // A password left blank is not changed
            if (($definition['type'] ?? null) === 'password' && blank($value)) {
                continue;
            }

            $cast = ConfigurationDefinition::cast($definition, $value);

            if (($definition['type'] ?? null) !== 'password' && self::same($cast, $setting->value)) {
                continue;
            }

            $set["configurations.{$name}"] = $cast;
        }

        foreach ($resets as $name) {
            $name = (string) $name;

            // What is fixed at activation was not chosen, and is not given back
            if (isset($declared[$name]) && ! SettingValue::for($app_instance, $name)->persistent) {
                $forget[] = "configurations.{$name}";
                unset($set["configurations.{$name}"]);
            }
        }

        if ($set !== [] || $forget !== []) {
            $app_instance->updateSettings($set, $forget);
        }
    }

    /**
     * The configurations the profile of the app says the customer may change, by name.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function declared(AppInstance $app_instance): array
    {
        $declared = [];

        foreach (Application::profileFor($app_instance)->configurations() as $name => $definition) {
            if (ConfigurationDefinition::personalized((array) $definition, $app_instance->plan, (string) $name)) {
                $declared[(string) $name] = ConfigurationDefinition::normalize((string) $name, (array) $definition);
            }
        }

        return $declared;
    }

    /** A password is never sent, and JSON is the text the field shows */
    private static function shown(string $type, mixed $value): mixed
    {
        return match ($type) {
            'password' => blank($value) ? '' : InstanceSettingsForm::MASK,
            'json' => $value === null ? '' : json_encode($value),
            default => $value,
        };
    }

    /** Whether two values are the same one: a number as text is, and an empty one is */
    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return json_encode($a) === json_encode($b);
        }

        return (string) $a === (string) $b;
    }
}
