<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\AppPlan;
use App\Rules\PredefinedValueRule;
use App\Support\Facades\Application;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The admin's form for the configurations of one app plan: what it accepts, what it writes, and which apps keep a
 * value of their own (docs/app-plan-settings-plan.md, Slice 2). It is what InstanceSettingsForm is for an app: the
 * plan's page and the bulk editor both go through it, so a value is validated and kept in one way.
 *
 * A plan holds a value for every configuration its profile declares, so that a later change of a profile's default
 * does not reach it. The form writes the values it is given; one it is not given keeps what the plan holds, or the
 * default when the plan holds none. What the plan adds for itself is the list it is given, and nothing else.
 */
final class PlanSettingsForm
{
    /** The types a setting a plan adds for itself may have */
    private const TYPES = ['string', 'int', 'bool', 'password', 'textarea', 'enum', 'yaml', 'json'];

    /** Under `override`, and not the name of a configuration */
    private const RESERVED = ['chart', 'pvc'];

    /** What a name a plan adds may be */
    private const NAME = '/^[A-Za-z][A-Za-z0-9_.-]*$/';

    /**
     * The rules for the values a request holds, keyed `<prefix>configurations.<name>`: the profile's for each name it
     * declares, and the type's for each setting the plan adds. A blank is allowed where the definition does not say
     * otherwise, since a plan may keep one.
     *
     * @param  array<string, mixed>  $configurations  the values the request holds, by name
     * @param  array<string, mixed>  $input  the settings the request adds, by name
     * @return array<string, array<int, mixed>>
     *
     * @throws ValidationException when the request adds a setting under a name a plan may not use
     */
    public static function rules(AppPlan $plan, array $configurations, array $input, string $prefix = ''): array
    {
        self::refuseNames($plan, $input, $prefix);

        $rules = [];

        foreach (self::declared($plan) as $name => $definition) {
            $rules["{$prefix}configurations.{$name}"] = self::withPredefined(ConfigurationDefinition::rules($definition, true), $definition, $configurations[$name] ?? null);
        }

        foreach (self::additional($plan, $configurations, $input) as $name => $config) {
            $definition = ConfigurationDefinition::normalize($name, $config, ConfigurationDefinition::PLAN);
            $rules["{$prefix}configurations.{$name}"] = self::withPredefined(ConfigurationDefinition::rules($definition, true), $definition, $configurations[$name] ?? null);
        }

        return $rules;
    }

    /**
     * The rules, for a value that has a predefined value in it (`{url}`) or one written wrong: they are checked against
     * the text with an example for each, and a typo of a token is refused (PredefinedValueRule).
     *
     * @param  array<int, mixed>  $rules
     * @param  array<string, mixed>  $definition
     * @return array<int, mixed>
     */
    private static function withPredefined(array $rules, array $definition, mixed $value): array
    {
        if (! is_string($value) || ! PredefinedValues::allowedFor($definition)) {
            return $rules;
        }

        $only = PredefinedValues::onlyFor($definition);

        return PredefinedValues::hasTokens($value, $only) || PredefinedValues::mistake($value, $only) !== null
            ? [new PredefinedValueRule($rules, $only)]
            : $rules;
    }

    /**
     * The settings the plan keeps for itself after this request: the ones it has and the request adds, that still have
     * a value in the request, as they are given (the request's definition wins, so that items of a list renumbered
     * after a removal take their new one). One whose type is not one a plan may add is not kept.
     *
     * @param  array<string, mixed>  $configurations
     * @param  array<string, mixed>  $input
     * @return array<string, array<string, mixed>>
     */
    public static function additional(AppPlan $plan, array $configurations, array $input): array
    {
        $kept = [];

        foreach (array_merge($plan->additionalConfigs(), $input) as $config) {
            if (is_array($config) && isset($config['name'], $config['type']) && array_key_exists($config['name'], $configurations) && in_array($config['type'], self::TYPES, true)) {
                $kept[$config['name']] = $config;
            }
        }

        return $kept;
    }

    /**
     * What the plan keeps of which settings the customer may change: the names of the profile the request gives a
     * choice for that differs from the profile's own, so that a plan that agrees with the profile holds nothing and
     * follows it. A name the profile does not declare is not one a plan decides; null (no choices sent) is no change.
     *
     * @param  array<string, mixed>|null  $input  by name
     * @return array<string, bool>|null
     */
    public static function editable(AppPlan $plan, ?array $input): ?array
    {
        if ($input === null) {
            return null;
        }

        $kept = [];

        foreach (self::declared($plan) as $name => $definition) {
            if (array_key_exists($name, $input) && (bool) $input[$name] !== (bool) $definition['personalized']) {
                $kept[$name] = (bool) $input[$name];
            }
        }

        return $kept;
    }

    /**
     * What the plan's configurations are with these values: the form's, as their type keeps them. A name the form leaves
     * out keeps what the plan holds, else its default, and a password left blank is not changed.
     *
     * @param  array<string, mixed>  $given  validated values, by name
     * @param  array<string, array<string, mixed>>  $additional  what `additional()` gives
     * @return array<string, mixed>
     */
    public static function values(AppPlan $plan, array $given, array $additional): array
    {
        $stored = (array) $plan->setting('configurations');
        $values = [];

        foreach (self::declared($plan) as $name => $definition) {
            $values[$name] = self::value($definition, $given, $stored);
        }

        foreach ($additional as $name => $config) {
            $values[$name] = self::value(ConfigurationDefinition::normalize($name, $config, ConfigurationDefinition::PLAN), $given, $stored);
        }

        return $values;
    }

    /**
     * Writes the values and the settings the plan adds, together, to the plan as it is stored now: the row is read
     * again under its lock, so that what another request wrote since this one read the plan is not erased.
     *
     * @param  array<string, mixed>  $given  validated values, by name
     * @param  array<string, array<string, mixed>>  $additional  what `additional()` gives
     * @param  array<string, bool>|null  $editable  what `editable()` gives; null leaves the plan's choices as they are
     */
    public static function apply(AppPlan $plan, array $given, array $additional, ?array $editable = null): void
    {
        DB::transaction(function () use ($plan, $given, $additional, $editable) {
            $stored = AppPlan::query()->whereKey($plan->getKey())->lockForUpdate()->first() ?? $plan;

            $stored->updateSettings(array_merge([
                'configurations' => self::values($stored, $given, $additional),
                'additionalConfigs' => $additional,
            ], $editable === null ? [] : ['customerEditable' => $editable]));
            $stored->save();
        });

        $plan->refresh();
    }

    /**
     * The groups the plan's settings fall into, in the order they first appear, with the titles the instance page
     * gives them, so that the same setting sits under the same heading on both pages.
     *
     * @param  array<string, array<string, mixed>>  $configs
     * @return array<int, array{id: string, title: string}>
     */
    public static function groups(array $configs): array
    {
        $ids = [];

        foreach ($configs as $config) {
            $ids[(string) ($config['group'] ?? 'general')] = true;
        }

        return array_map(fn (string $id) => [
            'id' => $id,
            'title' => Lang::has("admin.instance_settings.groups.{$id}") ? __("admin.instance_settings.groups.{$id}") : Str::headline($id),
        ], array_keys($ids));
    }

    /**
     * How many apps are on the plan, and for each name how many keep a value of their own for it (a pin, or the
     * instance's own), so that a change to the plan does not reach them.
     *
     * @param  array<int, string>  $names
     * @return array{apps: int, own: array<string, int>}
     */
    public static function keeping(AppPlan $plan, array $names): array
    {
        $apps = 0;
        $own = [];

        self::appsOn($plan)->each(function (AppInstance $app_instance) use ($names, &$apps, &$own) {
            $apps++;

            foreach (array_intersect($names, self::held($app_instance)) as $name) {
                $own[$name] = ($own[$name] ?? 0) + 1;
            }
        });

        ksort($own);

        return ['apps' => $apps, 'own' => $own];
    }

    /**
     * The apps on the plan that keep a value of their own for one name, and whether it is a pin or the instance's own.
     *
     * @return array<int, array{id: int, organization_id: int, label: string, kind: string}>
     */
    public static function instances(AppPlan $plan, string $name): array
    {
        $found = [];

        self::appsOn($plan)->each(function (AppInstance $app_instance) use ($name, &$found) {
            $kind = match (true) {
                array_key_exists($name, (array) Arr::get((array) $app_instance->settings, 'override', [])) => 'pin',
                array_key_exists($name, (array) Arr::get((array) $app_instance->settings, 'configurations', [])) => 'instance',
                default => null,
            };

            if ($kind !== null) {
                $found[] = ['id' => $app_instance->id, 'organization_id' => $app_instance->organization_id, 'label' => (string) $app_instance->label, 'kind' => $kind];
            }
        });

        return $found;
    }

    /**
     * @return \Illuminate\Support\LazyCollection<int, AppInstance>
     */
    private static function appsOn(AppPlan $plan)
    {
        return AppInstance::query()->where('plan_id', $plan->id)->where('status', '!=', AppInstance::STATUS_EXAMPLE)->lazyById();
    }

    /**
     * @return array<int, string>
     */
    private static function held(AppInstance $app_instance): array
    {
        return array_map('strval', array_unique(array_merge(
            array_keys((array) Arr::get((array) $app_instance->settings, 'override', [])),
            array_keys((array) Arr::get((array) $app_instance->settings, 'configurations', [])),
        )));
    }

    /**
     * The configurations the plan's profile declares, by name.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function declared(AppPlan $plan): array
    {
        $declared = [];

        foreach (Application::profileFor($plan)->configurations() as $name => $definition) {
            $declared[(string) $name] = ConfigurationDefinition::normalize((string) $name, (array) $definition);
        }

        return $declared;
    }

    /**
     * One value, as the definition's type keeps it. A blank text stays blank, as a plan may keep one.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $given
     * @param  array<string, mixed>  $stored
     */
    private static function value(array $definition, array $given, array $stored): mixed
    {
        $name = $definition['name'];

        if (! array_key_exists($name, $given)) {
            return array_key_exists($name, $stored) ? $stored[$name] : $definition['default'];
        }

        $value = $given[$name];

        if ($definition['type'] === 'password') {
            return self::password($value, $stored[$name] ?? null);
        }

        if ($value === null && in_array($definition['type'], ['string', 'enum', 'textarea', 'yaml'], true)) {
            return null;
        }

        return ConfigurationDefinition::cast($definition, $value);
    }

    /**
     * A password as the plan keeps it: encrypted once, so one that is already is left as it is, and a blank one keeps
     * what the plan holds.
     */
    private static function password(mixed $value, mixed $stored): mixed
    {
        if (! $value) {
            return $stored;
        }

        try {
            Crypt::decryptString($value);

            return $value;
        } catch (DecryptException) {
            return Crypt::encryptString($value);
        }
    }

    /**
     * A plan cannot add a setting under the name of one its profile declares, one that is reserved under `override`, or
     * one that is not a name. A setting it already has is not refused, whatever it is named: it is the plan's to keep.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    private static function refuseNames(AppPlan $plan, array $input, string $prefix): void
    {
        $declared = self::declared($plan);
        $has = $plan->additionalConfigs();
        $errors = [];

        foreach (array_keys($input) as $name) {
            $name = (string) $name;

            if (array_key_exists($name, $has)) {
                continue;
            }

            if (array_key_exists($name, $declared) || in_array(explode('.', $name)[0], self::RESERVED, true) || ! preg_match(self::NAME, $name)) {
                $errors["{$prefix}additionalConfigs.{$name}"] = __('admin.plan_settings.refused_name', ['name' => $name]);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
