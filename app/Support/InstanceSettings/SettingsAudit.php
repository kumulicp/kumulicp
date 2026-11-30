<?php

namespace App\Support\InstanceSettings;

use App\Actions\Apps\ApplicationWebMove;
use App\AppInstance;
use App\AppPlan;
use App\Services\AppInstance\PendingAppChanges;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;
use Throwable;

/**
 * What the app instances' settings hold, read from the database and changed in no way (docs/instance-settings-plan.md,
 * Slice 0). It answers what the plan needs to know before anything is moved: which top-level keys there are and
 * whose they are, which configuration values nothing reads, which overrides are ignored, where an override and an
 * instance's own value are both there and which one wins, what shapes features are stored in, and whether the keys the
 * volume stack takes out are gone.
 *
 * Whether a value is read is decided the way AppInstanceService::configuration() decides it, so that what is reported
 * as ignored is ignored:
 *
 *  - `override.<name>` is read only when the configuration is not persistent;
 *  - `configurations.<name>` is read only when it is persistent or personalized;
 *  - persistent is the profile's flag, or the plan's own for a configuration it adds; personalized is the profile's.
 *
 * An app is "built in" when its profile is a class of the core, and from a plugin when it is any other.
 */
final class SettingsAudit
{
    public const BUILT_IN = 'built-in';

    public const PLUGIN = 'plugin';

    public const UNKNOWN = 'unknown';

    /** The most instances named for any one finding */
    private const EXAMPLES = 10;

    /** Keys under `override` that are not the name of a configuration */
    private const OVERRIDE_RESERVED = ['chart', 'pvc'];

    /**
     * The keys of an instance's settings that the plan knows what to do with, and whose they are.
     * (The registry the plan's slice 1 builds replaces this list.)
     *
     * @var array<string, string>
     */
    public const KNOWN_KEYS = [
        'configurations' => 'values',
        'override' => 'values',
        'features' => 'features',
        'volumes' => 'volumes',
        'self_registration_enabled' => 'customer',
        'sso' => 'system',
        'sso_client_id' => 'system',
        'sso_client_secret' => 'system',
        'site_api_key' => 'system',
        'availability' => 'system',
        'maintenance' => 'system',
        PendingAppChanges::SETTING => 'system',
        ApplicationWebMove::QUIESCE_SETTING => 'system',
        'managed_externally' => 'system',
        'storage_quota' => 'system',
        'expand_storage' => 'system',
        // The volume stack stops writing these
        'existing_claim' => 'going away',
        'chart_storage' => 'going away',
    ];

    /**
     * @return array<string, mixed>
     */
    public function run(): array
    {
        $report = [
            'instances' => 0,
            'profile_unavailable' => 0,
            'keys' => [],
            'unknown_keys' => [],
            'ignored_overrides' => $this->finding(),
            'dead_values' => $this->finding(),
            'undeclared' => $this->finding(),
            'both_layers' => $this->finding(),
            'null_values' => $this->finding(),
            'feature_shapes' => [],
            'feature_overrides' => $this->finding(),
            'release_names' => $this->finding(),
            'legacy_volume_keys' => $this->finding(),
            'plans_with_flags' => $this->finding(),
        ];

        AppInstance::query()
            ->where('status', '!=', AppInstance::STATUS_EXAMPLE)
            ->lazyById()
            ->each(function (AppInstance $app_instance) use (&$report) {
                $this->inspect($app_instance, $report);
            });

        AppPlan::query()->lazyById()->each(function (AppPlan $plan) use (&$report) {
            $this->inspectPlan($plan, $report);
        });

        ksort($report['keys']);
        ksort($report['feature_shapes']);

        // What is reported is how many instances, not which: the examples say which
        foreach (['ignored_overrides', 'dead_values', 'undeclared', 'both_layers', 'null_values', 'feature_overrides', 'release_names', 'legacy_volume_keys'] as $finding) {
            $report[$finding]['instances'] = count($report[$finding]['instances']);
        }

        unset($report['plans_with_flags']['instances']);

        foreach ($report['keys'] as $key => $by_source) {
            if (! array_key_exists($key, self::KNOWN_KEYS)) {
                $report['unknown_keys'][$key] = $by_source;
            }
        }

        return $report;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function inspect(AppInstance $app_instance, array &$report): void
    {
        $report['instances']++;

        $settings = (array) $app_instance->settings;
        $profile = null;

        try {
            $profile = Application::profileFor($app_instance);
        } catch (Throwable) {
            $report['profile_unavailable']++;
        }

        $source = match (true) {
            $profile === null => self::UNKNOWN,
            str_starts_with($profile::class, 'App\\') => self::BUILT_IN,
            default => self::PLUGIN,
        };

        foreach (array_keys($settings) as $key) {
            $key = (string) $key;
            $report['keys'][$key][$source] = ($report['keys'][$key][$source] ?? 0) + 1;
        }

        $this->inspectLegacy($app_instance, $settings, $report);
        $this->inspectFeatures($app_instance, $settings, $report);

        if ($profile !== null) {
            $this->inspectConfigurations($app_instance, $settings, $profile, $report);
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $report
     */
    private function inspectLegacy(AppInstance $app_instance, array $settings, array &$report): void
    {
        foreach (['existing_claim', 'chart_storage'] as $key) {
            if (Arr::has($settings, $key)) {
                $this->note($report['legacy_volume_keys'], $app_instance, $key);
            }
        }

        if (Arr::has($settings, 'override.pvc')) {
            $this->note($report['legacy_volume_keys'], $app_instance, 'override.pvc');
        }

        if (Arr::has($settings, 'override.chart')) {
            $this->note($report['release_names'], $app_instance, 'override.chart');
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $report
     */
    private function inspectFeatures(AppInstance $app_instance, array $settings, array &$report): void
    {
        foreach ((array) Arr::get($settings, 'features', []) as $name => $feature) {
            if (! is_array($feature)) {
                $report['feature_shapes']['(not a map)'] = ($report['feature_shapes']['(not a map)'] ?? 0) + 1;

                continue;
            }

            $keys = array_map('strval', array_keys($feature));
            sort($keys);
            $shape = implode(',', $keys) ?: '(empty)';

            $report['feature_shapes'][$shape] = ($report['feature_shapes'][$shape] ?? 0) + 1;

            if (($feature['override'] ?? false) === true) {
                $this->note($report['feature_overrides'], $app_instance, (string) $name);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $report
     */
    private function inspectConfigurations(AppInstance $app_instance, array $settings, object $profile, array &$report): void
    {
        $overrides = Arr::except((array) Arr::get($settings, 'override', []), self::OVERRIDE_RESERVED);
        $own = (array) Arr::get($settings, 'configurations', []);
        $added = (array) $app_instance->plan?->additionalConfigs();

        foreach (array_unique(array_merge(array_keys($overrides), array_keys($own))) as $name) {
            $name = (string) $name;
            $has_override = array_key_exists($name, $overrides);
            $has_own = array_key_exists($name, $own);
            $definition = $profile->configuration($name);
            $addition = $added[$name] ?? null;

            if ($has_override && $overrides[$name] === null) {
                $this->note($report['null_values'], $app_instance, "override.{$name}");
            }

            if ($has_own && $own[$name] === null) {
                $this->note($report['null_values'], $app_instance, "configurations.{$name}");
            }

            if ($definition === null && $addition === null) {
                $this->note($report['undeclared'], $app_instance, $name.' ('.implode(' and ', array_filter([
                    $has_override ? 'override' : null,
                    $has_own ? 'configurations' : null,
                ])).')');

                continue;
            }

            $persistent = (bool) Arr::get((array) $definition, 'persistent', false) || (bool) Arr::get((array) $addition, 'persistent', false);
            $personalized = (bool) Arr::get((array) $definition, 'personalized', false);

            if ($has_override && $persistent) {
                $this->note($report['ignored_overrides'], $app_instance, $name);
            }

            if ($has_own && ! $persistent && ! $personalized) {
                $this->note($report['dead_values'], $app_instance, $name);
            }

            if ($has_override && $has_own) {
                $this->note($report['both_layers'], $app_instance, $name.' (the '.($persistent ? 'instance\'s own value' : 'override').' wins)');
            }
        }
    }

    /**
     * A plan can add a configuration with flags of its own; which of them are read is for the plan to decide.
     *
     * @param  array<string, mixed>  $report
     */
    private function inspectPlan(AppPlan $plan, array &$report): void
    {
        foreach ((array) Arr::get((array) $plan->settings, 'additionalConfigs', []) as $name => $config) {
            foreach (['persistent', 'personalized', 'aspect'] as $flag) {
                if (is_array($config) && Arr::has($config, $flag)) {
                    $report['plans_with_flags']['count']++;

                    if (count($report['plans_with_flags']['examples']) < self::EXAMPLES) {
                        $report['plans_with_flags']['examples'][] = "plan {$plan->id}: {$name} has {$flag}";
                    }
                }
            }
        }
    }

    /**
     * @return array{count: int, instances: array<int, true>, examples: array<int, string>}
     */
    private function finding(): array
    {
        return ['count' => 0, 'instances' => [], 'examples' => []];
    }

    /**
     * @param  array{count: int, instances: array<int, true>, examples: array<int, string>}  $finding
     */
    private function note(array &$finding, AppInstance $app_instance, string $what): void
    {
        $finding['count']++;
        $finding['instances'][$app_instance->id] = true;

        if (count($finding['examples']) < self::EXAMPLES) {
            $finding['examples'][] = "{$app_instance->id}: {$what}";
        }
    }
}
