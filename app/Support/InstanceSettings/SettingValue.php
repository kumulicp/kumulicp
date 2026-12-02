<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;

/**
 * One configuration of an app instance as it is now: the value it has, which layer that comes from, and what
 * every layer holds, whether it is read or not (docs/instance-settings-plan.md, "The model"). It is what
 * AppInstanceService::configuration() answers with, and the one place that decides which layer wins:
 *
 *  - the admin's pin, `override.<name>`, which is read only when the configuration is not persistent;
 *  - the instance's own value, `configurations.<name>`, which is read only when the configuration is persistent or
 *    personalized: a copy of the plan's value made when the app was activated, or what the customer chose;
 *  - the plan's, `configurations.<name>` of its settings;
 *  - the profile's default.
 *
 * Whether a configuration is persistent is the profile's flag, or the plan's own for a configuration it adds;
 * personalized is the profile's flag. A layer holds a value when its key is there, so a stored null is a value, as
 * it has always been.
 *
 * It is read from the instance as it is when asked for, and changes nothing.
 */
final class SettingValue
{
    public const PIN = 'pin';

    public const INSTANCE = 'instance';

    public const PLAN = 'plan';

    // The profile's, named for what it is called in the settings: `default`
    public const PROFILE = 'default';

    // No layer holds a value
    public const NONE = 'none';

    /** The layers, from the one that wins down */
    public const LAYERS = [self::PIN, self::INSTANCE, self::PLAN, self::PROFILE];

    /**
     * @param  array<string, array{value: mixed}|null>  $layers  what each layer holds, by layer: `['value' => ...]`
     *                                                          where it holds one (a null included), null where it holds none
     */
    private function __construct(
        public readonly string $name,
        public readonly string $source,
        public readonly mixed $value,
        public readonly bool $persistent,
        public readonly bool $personalized,
        public readonly array $layers,
    ) {}

    public static function for(AppInstance $app_instance, string $name): self
    {
        $settings = (array) $app_instance->settings;
        $plan = $app_instance->plan;
        $definition = (array) Application::profileFor($app_instance)->configuration($name);

        $persistent = (bool) Arr::get($definition, 'persistent', false)
            || (bool) Arr::get((array) $plan?->additionalConfigs(), "{$name}.persistent", false);
        $personalized = (bool) Arr::get($definition, 'personalized', false);

        $layers = [
            self::PIN => Arr::has($settings, "override.{$name}") ? ['value' => Arr::get($settings, "override.{$name}")] : null,
            self::INSTANCE => Arr::has($settings, "configurations.{$name}") ? ['value' => Arr::get($settings, "configurations.{$name}")] : null,
            self::PLAN => $plan && Arr::has($plan->settings ?? [], "configurations.{$name}") ? ['value' => $plan->setting("configurations.{$name}")] : null,
            self::PROFILE => Arr::has($definition, 'default') ? ['value' => Arr::get($definition, 'default')] : null,
        ];

        $source = self::NONE;

        foreach (self::LAYERS as $layer) {
            if ($layers[$layer] !== null && self::isRead($layer, $persistent, $personalized)) {
                $source = $layer;

                break;
            }
        }

        return new self($name, $source, $source === self::NONE ? null : $layers[$source]['value'], $persistent, $personalized, $layers);
    }

    /** Whether any layer holds a value for it */
    public function has(): bool
    {
        return $this->source !== self::NONE;
    }

    /**
     * What the configuration would be without the admin's pin: the layer under it, and its value. What a reset
     * of the pin shows.
     *
     * @return array{source: string, value: mixed}
     */
    public function beneath(): array
    {
        foreach (self::LAYERS as $layer) {
            if ($layer !== self::PIN && $this->layers[$layer] !== null && self::isRead($layer, $this->persistent, $this->personalized)) {
                return ['source' => $layer, 'value' => $this->layers[$layer]['value']];
            }
        }

        return ['source' => self::NONE, 'value' => null];
    }

    /**
     * Whether a layer is read for this configuration at all. A layer that is not read can hold a value, which
     * nothing uses: an override of a persistent configuration, or a value of the instance's own for one that
     * is neither persistent nor personalized.
     */
    public function reads(string $layer): bool
    {
        return self::isRead($layer, $this->persistent, $this->personalized);
    }

    private static function isRead(string $layer, bool $persistent, bool $personalized): bool
    {
        return match ($layer) {
            self::PIN => ! $persistent,
            self::INSTANCE => $persistent || $personalized,
            default => true,
        };
    }
}
