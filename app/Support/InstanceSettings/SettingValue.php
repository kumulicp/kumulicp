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
 *  - the admin's pin, `override.<name>`, which is read for every configuration, persistent ones included;
 *  - the instance's own value, `configurations.<name>`, which is read only when the configuration is persistent or
 *    personalized: a copy of the plan's value made when the app was activated, or what the customer chose;
 *  - the plan's, `configurations.<name>` of its settings;
 *  - the profile's default.
 *
 * Whether a configuration is persistent is the profile's flag, or the plan's own for a configuration it adds;
 * personalized is the profile's flag. A layer holds a value when its key is there, so a stored null is a value, as
 * it has always been.
 *
 * What the plan says (and what the instance copied from it, for a persistent one) may hold predefined values such as
 * `{url}` (PredefinedValues). `value` is the text with the instance's own filled in, and `raw` is the text as stored:
 * what is compared with the plan's is `raw`, what is used and shown for the app is `value`. The layers always hold
 * the text as stored. An admin's pin, and what a customer chose, are exactly what was typed.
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
        public readonly mixed $raw = null,
        // Fills in the predefined values of what a layer holds, for the layers the plan decides; null where it takes none
        private readonly ?\Closure $filler = null,
    ) {}

    public static function for(AppInstance $app_instance, string $name): self
    {
        $settings = (array) $app_instance->settings;
        $plan = $app_instance->plan;
        $definition = (array) Application::profileFor($app_instance)->configuration($name);
        // A setting the plan adds for itself has no definition of the profile's: its own says what type it is
        $shape = $definition ?: (array) Arr::get((array) $plan?->additionalConfigs(), $name);

        $persistent = (bool) Arr::get($definition, 'persistent', false)
            || (bool) Arr::get((array) $plan?->additionalConfigs(), "{$name}.persistent", false);
        $personalized = ConfigurationDefinition::personalized($definition, $plan, $name);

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

        $raw = $source === self::NONE ? null : $layers[$source]['value'];
        $filler = PredefinedValues::allowedFor($shape)
            ? fn (mixed $value) => PredefinedValues::resolve($value, $app_instance, PredefinedValues::onlyFor($shape))
            : null;
        $setting = new self($name, $source, $raw, $persistent, $personalized, $layers, $raw, $filler);

        return $setting->withValue($setting->shown($source, $raw));
    }

    private function withValue(mixed $value): self
    {
        return new self($this->name, $this->source, $value, $this->persistent, $this->personalized, $this->layers, $this->raw, $this->filler);
    }

    /**
     * What a layer's value is for the app: with its predefined values filled in, where the plan decides it (the plan's,
     * the profile's, and the instance's copy of them for a persistent configuration). The pin and what the customer
     * chose are what was typed.
     */
    public function shown(string $layer, mixed $value): mixed
    {
        $decided = in_array($layer, [self::PLAN, self::PROFILE], true) || ($layer === self::INSTANCE && $this->persistent);

        return $decided && $this->filler ? ($this->filler)($value) : $value;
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
                return ['source' => $layer, 'value' => $this->shown($layer, $this->layers[$layer]['value'])];
            }
        }

        return ['source' => self::NONE, 'value' => null];
    }

    /**
     * Whether a layer is read for this configuration at all. A layer that is not read can hold a value, which
     * nothing uses: a value of the instance's own for a configuration that is neither persistent nor personalized.
     */
    public function reads(string $layer): bool
    {
        return self::isRead($layer, $this->persistent, $this->personalized);
    }

    private static function isRead(string $layer, bool $persistent, bool $personalized): bool
    {
        return match ($layer) {
            self::INSTANCE => $persistent || $personalized,
            default => true,
        };
    }
}
