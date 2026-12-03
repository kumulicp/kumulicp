<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use Illuminate\Support\Arr;

/**
 * The overrides an app instance holds of a persistent configuration, which were never read: a persistent
 * configuration read what the instance held and the plan's, and an override only for one that was not persistent. An
 * override is read for every configuration now (docs/instance-settings-plan.md, "The model"), so these would start
 * to apply, and an app would change for what an admin typed some time ago. They are set aside, under
 * `legacy.ignored_overrides`, where nothing reads them, and where they can be put back from.
 *
 * Only the names a profile or the plan declares as persistent are set aside. An override of a name nothing declares
 * was read (by `getOverride()`, as the ERPNext plugin reads its `username`), and is kept.
 */
final class IgnoredOverrides
{
    public const KEY = 'legacy.ignored_overrides';

    /**
     * The settings with the overrides that were not read set aside, or null where there are none.
     *
     * @return array<string, mixed>|null
     */
    public static function setAside(AppInstance $app_instance): ?array
    {
        $settings = (array) $app_instance->settings;
        $overrides = Arr::except((array) Arr::get($settings, 'override'), InstanceSettingsForm::OVERRIDE_RESERVED);

        if ($overrides === []) {
            return null;
        }

        $registry = InstanceSettings::for($app_instance);
        $moved = [];

        foreach ($overrides as $name => $value) {
            if ($registry->configuration((string) $name)['persistent'] ?? false) {
                $moved[(string) $name] = $value;
            }
        }

        if ($moved === []) {
            return null;
        }

        foreach ($moved as $name => $value) {
            Arr::forget($settings, "override.{$name}");
            Arr::set($settings, self::KEY.".{$name}", $value);
        }

        return $settings;
    }

    /**
     * The settings with what was set aside put back as overrides, or null where nothing was.
     *
     * @return array<string, mixed>|null
     */
    public static function putBack(AppInstance $app_instance): ?array
    {
        $settings = (array) $app_instance->settings;
        $moved = (array) Arr::get($settings, self::KEY);

        if ($moved === []) {
            return null;
        }

        foreach ($moved as $name => $value) {
            Arr::set($settings, "override.{$name}", $value);
        }

        Arr::forget($settings, self::KEY);

        if (Arr::get($settings, 'legacy') === []) {
            unset($settings['legacy']);
        }

        return $settings;
    }
}
