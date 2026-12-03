<?php

namespace App\Support\InstanceSettings;

use App\Actions\Apps\ApplicationWebMove;
use App\AppInstance;
use App\Services\AppInstance\PendingAppChanges;
use App\Support\Facades\Application;
use App\Support\FeatureChanges;
use App\Support\Redactor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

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

    /** Under `override`, and not a configuration's: the release's name and the claim a job found */
    public const OVERRIDE_RESERVED = ['chart', 'pvc'];

    // Shown as they are stored for the system's keys, and for these nothing is
    private const SECRET_KEYS = ['sso_client_id'];

    /** The core's system keys the page shows as sections (sections()), and not as keys as they are stored */
    private const SECTION_KEYS = [
        'sso', 'sso_client_id', 'sso_client_secret', 'site_api_key', 'availability', 'maintenance',
        PendingAppChanges::SETTING, ApplicationWebMove::QUIESCE_SETTING, 'managed_externally', 'storage_quota', 'expand_storage',
    ];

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
     * What the JSON of the settings holds: what an admin may change, and not what the system keeps. The keys the
     * registry gives the admin (configurations, overrides, features, volumes, and a plugin's own), without the
     * release's name and the claim a job found.
     *
     * @return array<string, mixed>
     */
    public static function editable(AppInstance $app_instance): array
    {
        $settings = Arr::only((array) $app_instance->settings, self::editableKeys($app_instance));

        if (isset($settings['override'])) {
            $settings['override'] = Arr::except((array) $settings['override'], self::OVERRIDE_RESERVED);
        }

        return $settings;
    }

    /**
     * Replaces what an admin may change with what is given, and keeps everything else as it is stored now, under the
     * row's lock: the system's keys, the customer's, a key nothing declares, and the release's name.
     *
     * @param  array<string, mixed>  $posted
     */
    public static function replace(AppInstance $app_instance, array $posted): void
    {
        $editable = self::editableKeys($app_instance);

        if ($refused = array_diff(array_map('strval', array_keys($posted)), $editable)) {
            throw ValidationException::withMessages(['settings' => __('admin.instance_settings.not_editable', ['keys' => implode(', ', $refused)])]);
        }

        DB::transaction(function () use ($app_instance, $posted, $editable) {
            $locked = $app_instance->exists ? AppInstance::query()->whereKey($app_instance->getKey())->lockForUpdate()->first() : null;
            $stored = (array) ($locked ? $locked->settings : $app_instance->settings);

            $settings = Arr::except($stored, $editable) + $posted;

            // What the charts keep under `override` is not the page's to remove
            $kept = Arr::only((array) Arr::get($stored, 'override'), self::OVERRIDE_RESERVED);

            if ($kept) {
                $settings['override'] = array_merge((array) ($settings['override'] ?? []), $kept);
            }

            $app_instance->settings = $settings;
            $app_instance->save();
        });
    }

    /**
     * What the system keeps in the settings, for the page to show and not to change. The core's own keys come
     * as `sections` (see sections()), each in the words of what it is for; the rest (a key of the profile's, a key
     * nothing declares, a key going away with the volume stack, what is kept under `override` for the charts)
     * comes as `keys`, as it is stored. And the pins on names nothing declares. Secrets are never sent.
     *
     * @return array{sections: array<int, array<string, mixed>>, keys: array<int, array<string, mixed>>, undeclared_pins: array<string, mixed>}
     */
    public static function system(AppInstance $app_instance): array
    {
        $settings = (array) $app_instance->settings;
        $registry = InstanceSettings::for($app_instance);
        $editable = self::editableKeys($app_instance);
        $keys = [];

        foreach ($settings as $key => $value) {
            if (! in_array((string) $key, $editable, true) && ! in_array((string) $key, self::SECTION_KEYS, true)) {
                $entry = $registry->get((string) $key);

                $keys[] = ['key' => (string) $key, 'source' => $entry['source'] ?? 'unknown', 'legacy' => $entry['legacy'] ?? false, 'value' => self::mask((string) $key, $value)];
            }
        }

        foreach (self::OVERRIDE_RESERVED as $reserved) {
            if (Arr::has($settings, "override.{$reserved}")) {
                $keys[] = ['key' => "override.{$reserved}", 'source' => InstanceSettings::CORE_SOURCE, 'legacy' => false, 'value' => Arr::get($settings, "override.{$reserved}")];
            }
        }

        $declared = self::declared($app_instance);
        $pins = Arr::except((array) Arr::get($settings, 'override'), self::OVERRIDE_RESERVED);

        return [
            'sections' => self::sections($settings),
            'keys' => $keys,
            'undeclared_pins' => Redactor::redact(array_diff_key($pins, $declared)),
        ];
    }

    /**
     * The core's system keys as the page reads them: a section for each that is there, of rows of a label (the
     * page's own words for it) and a value of a type the page knows how to show. Of the SSO's client the page is
     * told whether it is set, never what it is.
     *
     * @param  array<string, mixed>  $settings
     * @return array<int, array{id: string, rows: array<int, array{label: string, type: string, value: mixed}>}>
     */
    public static function sections(array $settings): array
    {
        $row = fn (string $label, string $type, mixed $value) => ['label' => $label, 'type' => $type, 'value' => $value];
        $has = fn (string $key) => Arr::has($settings, $key) && filled(Arr::get($settings, $key));
        $sections = [];

        if ($has('sso') || $has('sso_client_id') || $has('sso_client_secret')) {
            $sections[] = ['id' => 'sso', 'rows' => array_values(array_filter([
                $has('sso.slug') ? $row('slug', 'text', (string) Arr::get($settings, 'sso.slug')) : null,
                $has('sso.pk') ? $row('provider', 'text', (string) Arr::get($settings, 'sso.pk')) : null,
                $row('client', 'set', $has('sso_client_id')),
                $row('secret', 'set', $has('sso_client_secret')),
            ]))];
        }

        if ($has('availability')) {
            $sections[] = ['id' => 'availability', 'rows' => array_values(array_filter([
                $has('availability.since') ? $row('since', 'date', Arr::get($settings, 'availability.since')) : null,
                $has('availability.previous_status') ? $row('previousStatus', 'text', (string) Arr::get($settings, 'availability.previous_status')) : null,
                $has('availability.blocked_at') ? $row('blockedAt', 'date', Arr::get($settings, 'availability.blocked_at')) : null,
            ]))];
        }

        if (Arr::has($settings, 'maintenance')) {
            $sections[] = ['id' => 'maintenance', 'rows' => [$row('enabled', 'bool', (bool) Arr::get($settings, 'maintenance.enabled'))]];
        }

        if ($has(PendingAppChanges::SETTING)) {
            $sections[] = ['id' => 'pending', 'rows' => array_map(
                fn ($change) => $row((string) $change, 'bool', true),
                array_keys(array_filter((array) Arr::get($settings, PendingAppChanges::SETTING))),
            )];
        }

        $others = array_values(array_filter([
            Arr::has($settings, ApplicationWebMove::QUIESCE_SETTING) ? $row('quiesced', 'bool', (bool) Arr::get($settings, ApplicationWebMove::QUIESCE_SETTING)) : null,
            Arr::has($settings, 'managed_externally') ? $row('managedExternally', 'bool', (bool) Arr::get($settings, 'managed_externally')) : null,
            $has('storage_quota') ? $row('storageQuota', 'text', is_scalar($quota = Arr::get($settings, 'storage_quota')) ? (string) $quota : json_encode($quota)) : null,
            Arr::has($settings, 'expand_storage') ? $row('expandStorage', 'bool', (bool) Arr::get($settings, 'expand_storage')) : null,
            $has('site_api_key') ? $row('siteApiKey', 'set', true) : null,
        ]));

        if ($others) {
            $sections[] = ['id' => 'other', 'rows' => $others];
        }

        return $sections;
    }

    /**
     * What the page shows of the features: what the plan says of each, what the app has, and whether an admin has
     * overridden the plan for this app (and what the customer had chosen, which taking the override off gives back).
     * What a feature keeps secret is never sent.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function features(AppInstance $app_instance): array
    {
        return collect(Application::instance($app_instance)->features()->rebuild()->all())->map(function (array $feature, string $name) use ($app_instance) {
            $stored = (array) $app_instance->setting("features.{$name}");
            $overridden = ($stored['override'] ?? false) === true;
            $secrets = $feature['class']->secretSettings();
            $schema = (array) $feature['class']->admin_settings();
            // Only what an admin can give it: the rest (the feature's auto settings, worked out per app) is not theirs
            // to send back, and applyOverride() turns away a setting the feature does not declare
            $settings = Arr::only((array) ($overridden ? Arr::get($stored, 'settings') : $feature['settings']), array_keys($schema));

            return [
                'name' => $name,
                'label' => $feature['label'],
                'description' => $feature['description'],
                'plan_status' => $feature['plan_status'] ?? 'disabled',
                'price' => $feature['price'],
                'status' => $feature['status'],
                'overridden' => $overridden,
                'previous' => $overridden ? Arr::get($stored, 'previous.status') : null,
                // What an admin can give it: by name, as the feature declares them
                'schema' => $schema,
                'settings' => collect($settings)->map(fn ($value, $key) => in_array($key, $secrets, true) && filled($value) ? self::MASK : $value)->all(),
            ];
        })->values()->all();
    }

    /**
     * Overrides the plan's for one feature of the app, or gives it back, and follows the change up as the customer's
     * is (see FeatureChanges) when it changes whether the app has the feature. A secret the feature keeps is stored
     * encrypted, and left as it is when it is blank. What the feature does not declare is refused.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function applyFeature(AppInstance $app_instance, string $name, bool $override, ?string $status, array $settings = []): void
    {
        $application = Application::instance($app_instance);
        $features = $application->features();

        try {
            if (! $override) {
                $features->removeOverride($name);
            } else {
                $secrets = $features->feature($name)['class']->secretSettings();
                $kept = (array) Arr::get((array) $app_instance->setting("features.{$name}"), 'settings');

                foreach ($settings as $key => $value) {
                    if (in_array($key, $secrets, true)) {
                        $settings[$key] = blank($value) ? ($kept[$key] ?? '') : Crypt::encryptString((string) $value);
                    }
                }

                $features->applyOverride($name, (string) $status, $settings);
            }
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['settings' => $exception->getMessage()]);
        }

        if ($features->updatedFeatures()->isNotEmpty()) {
            FeatureChanges::apply($application);
        }
    }

    /**
     * The whole of the settings, with the secrets taken out, for support to read.
     *
     * @return array<string, mixed>
     */
    public static function raw(AppInstance $app_instance): array
    {
        $raw = Redactor::redact((array) $app_instance->settings);

        foreach (self::SECRET_KEYS as $key) {
            if (isset($raw[$key])) {
                $raw[$key] = self::MASK;
            }
        }

        return $raw;
    }

    /** @return array<int, string> */
    private static function editableKeys(AppInstance $app_instance): array
    {
        return InstanceSettings::for($app_instance)->ownedBy(InstanceSettings::ADMIN);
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
     * A value as the configuration's type keeps it: a number, a switch, a list, JSON as it decodes, a password encrypted.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function cast(array $definition, mixed $value): mixed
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

    private static function mask(string $key, mixed $value): mixed
    {
        return in_array($key, self::SECRET_KEYS, true) && filled($value) ? self::MASK : Redactor::redact([$key => $value])[$key];
    }
}
