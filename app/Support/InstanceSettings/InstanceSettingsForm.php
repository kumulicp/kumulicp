<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\Support\Facades\Application;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The admin's form for the settings of one app instance: what the page shows, what it accepts and what it writes
 * (docs/instance-settings-plan.md, Slice 3). It is what VolumesForm is for volumes.
 *
 * A configuration is changed by pinning it: `override.<name>` (see SettingValue). The form writes only what it is
 * given, in one write under the row's lock, and offers only the names a profile or the plan declares. What the
 * system keeps in the settings is never sent to the page and never written from it.
 */
final class InstanceSettingsForm
{
    public const MASK = '••••••••';

    private const STRING_TYPES = ['string', 'enum', 'password', 'textarea'];

    // The groups that are kinds of configuration, not a name's first part, and shown last
    private const KIND_GROUPS = ['install', 'customer'];

    /**
     * What the page shows of the configurations: cards by group, each with the configurations in it.
     *
     * @return array<int, array{id: string, title: string, blurb: string|null, items: array<int, array<string, mixed>>}>
     */
    public static function groups(AppInstance $app_instance): array
    {
        $groups = [];

        foreach (self::declared($app_instance) as $name => [$definition, $added]) {
            $field = self::field($app_instance, (string) $name, $definition, $added);
            $groups[$field['group']][] = $field;
        }

        $order = array_merge(array_diff(array_keys($groups), self::KIND_GROUPS), array_intersect(self::KIND_GROUPS, array_keys($groups)));

        return array_map(fn (string $id) => [
            'id' => $id,
            'title' => Lang::has("admin.instance_settings.groups.{$id}") ? __("admin.instance_settings.groups.{$id}") : Str::headline($id),
            'blurb' => Lang::has("admin.instance_settings.blurbs.{$id}") ? __("admin.instance_settings.blurbs.{$id}") : null,
            'items' => $groups[$id],
        ], $order);
    }

    /**
     * The rules for the pins a request holds, by the names it holds: each name's own, as the plan's form applies them.
     * A name that is not declared has none: apply() refuses it.
     *
     * @param  array<int, string>  $names
     * @return array<string, array<int, mixed>>
     */
    public static function rules(AppInstance $app_instance, array $names): array
    {
        $declared = self::declared($app_instance);
        $rules = [];

        foreach ($names as $name) {
            if (isset($declared[$name])) {
                $rules["pins.{$name}"] = self::rulesFor($declared[$name][0]);
            }
        }

        return $rules;
    }

    /**
     * Pins the configurations given and takes the pins off the ones to reset, together. A name that is not declared, or
     * whose pin would not be read, is refused, and nothing is written.
     *
     * @param  array<string, mixed>  $pins  name => value, already validated
     * @param  array<int, string>  $resets
     */
    public static function apply(AppInstance $app_instance, array $pins, array $resets): void
    {
        $declared = self::declared($app_instance);
        $errors = [];

        foreach (array_keys($pins) as $name) {
            $name = (string) $name;

            if (! isset($declared[$name])) {
                $errors["pins.{$name}"] = __('admin.instance_settings.unknown');
            } elseif (! SettingValue::for($app_instance, $name)->reads(SettingValue::PIN)) {
                $errors["pins.{$name}"] = __('admin.instance_settings.not_pinnable');
            }
        }

        foreach ($resets as $name) {
            if (! isset($declared[$name])) {
                $errors['resets'] = __('admin.instance_settings.unknown');
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $set = [];

        foreach ($pins as $name => $value) {
            $definition = $declared[$name][0];

            // A password left blank is not changed
            if (($definition['type'] ?? null) === 'password' && blank($value)) {
                continue;
            }

            $set["override.{$name}"] = self::cast($definition, $value);
        }

        $forget = [];

        foreach ($resets as $name) {
            if (! array_key_exists($name, $pins)) {
                $forget[] = "override.{$name}";
            }
        }

        $app_instance->updateSettings($set, $forget);
    }

    /**
     * The configurations the profile declares and the plan adds, by name: the definition, and whether the plan added it.
     *
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    private static function declared(AppInstance $app_instance): array
    {
        $declared = [];

        foreach (Application::profileFor($app_instance)->configurations() as $name => $definition) {
            $declared[(string) $name] = [(array) $definition, false];
        }

        foreach ((array) $app_instance->plan?->additionalConfigs() as $name => $definition) {
            $declared[(string) $name] ??= [(array) $definition, true];
        }

        return $declared;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private static function field(AppInstance $app_instance, string $name, array $definition, bool $added): array
    {
        $setting = SettingValue::for($app_instance, $name);
        $type = (string) ($definition['type'] ?? 'string');
        $mask = fn (mixed $value) => $type === 'password' ? (blank($value) ? '' : self::MASK) : $value;

        $plan = $setting->layers[SettingValue::PLAN] ?? $setting->layers[SettingValue::PROFILE];
        $pinned = $setting->layers[SettingValue::PIN] !== null;
        $beneath = $setting->beneath();

        return [
            'name' => $name,
            'label' => $definition['label'] ?? Str::headline($name),
            'type' => $type,
            'editor' => $definition['editor'] ?? null,
            'options' => $definition['options'] ?? null,
            'group' => self::groupOf($name, $setting),
            'persistent' => $setting->persistent,
            'personalized' => $setting->personalized,
            'added' => $added,
            'source' => $setting->source,
            'value' => $mask($setting->value),
            'pinned' => $pinned,
            'pin' => $pinned ? $mask($setting->layers[SettingValue::PIN]['value']) : null,
            // A pin that is held and would be read, or can be made
            'can_pin' => $setting->reads(SettingValue::PIN),
            'ignored_pin' => $pinned && ! $setting->reads(SettingValue::PIN),
            'beneath' => ['source' => $beneath['source'], 'value' => $mask($beneath['value'])],
            'plan' => $mask($plan['value'] ?? null),
            'differs' => in_array($setting->source, [SettingValue::PIN, SettingValue::INSTANCE], true) && $setting->value !== ($plan['value'] ?? null),
        ];
    }

    private static function groupOf(string $name, SettingValue $setting): string
    {
        return match (true) {
            $setting->personalized => 'customer',
            $setting->persistent => 'install',
            str_contains($name, '-') => Str::before($name, '-'),
            default => 'general',
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, mixed>
     */
    private static function rulesFor(array $definition): array
    {
        $type = (string) ($definition['type'] ?? 'string');
        $rules = $definition['validations'] ?? [];
        $rules = is_array($rules) ? $rules : array_filter(explode('|', (string) $rules));

        // A pin is a value: only text can be empty
        if (! in_array($type, self::STRING_TYPES, true)) {
            $rules = array_values(array_filter($rules, fn ($rule) => $rule !== 'nullable'));
        }

        $implied = ['int' => 'integer', 'bool' => 'boolean', 'yaml' => 'array', 'json' => 'json'][$type] ?? 'string';

        return in_array($implied, $rules, true) ? $rules : [...$rules, $implied];
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function cast(array $definition, mixed $value): mixed
    {
        return match ($definition['type'] ?? 'string') {
            'int' => (int) $value,
            'bool' => in_array($value, [true, 1, '1', 'on'], true),
            'yaml' => (array) $value,
            'json' => json_decode((string) $value, true),
            'password' => Crypt::encryptString((string) $value),
            default => (string) ($value ?? ''),
        };
    }
}
