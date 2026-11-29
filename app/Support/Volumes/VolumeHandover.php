<?php

namespace App\Support\Volumes;

use App\AppInstance;
use Illuminate\Validation\Rule;

/**
 * Gives an app's chart a volume that already exists, under a name chosen on purpose, instead of the one it
 * would make itself (docs/server-transitions-plan.md, "Persistent volume handover"). A volume restored from a
 * backup on another cluster comes back under its own claim, and a chart that made a claim of the same name
 * would collide with it.
 *
 * Every chart reads its volumes from `volumes.<name>`, so this is `Volumes` and `VolumeRules` and nothing
 * else: the volume that holds the files (the only one that takes a claim) is given the claim, and optionally
 * a class, an access mode and a size, and what was there is given back so it can be put back.
 */
final class VolumeHandover
{
    /** The volume of the app that can be given a claim that exists, if it has one */
    public static function volume(AppInstance $app_instance): ?Volume
    {
        $takes = array_filter(Volumes::for($app_instance)->all(), fn (Volume $volume) => $volume->takesClaim());

        // With several, which one the claim is for is not something to guess
        return count($takes) === 1 ? reset($takes) : null;
    }

    public static function supports(AppInstance $app_instance): bool
    {
        return self::volume($app_instance) !== null;
    }

    /**
     * What the app's chart can be given, for a form to show.
     *
     * @return array<int, string>
     */
    public static function fields(AppInstance $app_instance): array
    {
        $volume = self::volume($app_instance);

        if (! $volume) {
            return [];
        }

        // A chart that is never given an access mode has none
        return array_values(array_filter(['claim', $volume->accessMode() !== null ? 'access_mode' : null, 'storage_class', 'size']));
    }

    /**
     * The rules for the form, for the fields under $prefix when it is part of a bigger one ('storage.'). An
     * app with no volume that takes a claim can only start with a new one.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(AppInstance $app_instance, string $prefix = ''): array
    {
        $volume = self::volume($app_instance);

        if ($volume) {
            return VolumeRules::rulesFor($volume, $prefix);
        }

        return [...VolumeRules::rules($prefix), "{$prefix}volume" => ['required', Rule::in(['new'])]];
    }

    /**
     * Writes the handover into the app's settings.
     *
     * With an existing volume the claim is its name; with a new one the claim is cleared, since a claim kept
     * from the old volume would be looked for by a chart on another cluster. The access mode, storage class and
     * size are only written when given.
     *
     * Returns what each setting held before, for restore().
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{value: mixed}|null>
     */
    public static function apply(AppInstance $app_instance, array $values): array
    {
        $volume = self::volume($app_instance) ?? throw new \LogicException("{$app_instance->name} has no way to be given a volume");
        $writes = ['claim' => ($values['volume'] ?? null) === 'existing' ? (string) $values['claim'] : null];

        foreach (['access_mode', 'storage_class', 'size'] as $field) {
            if (filled($values[$field] ?? null)) {
                $writes[$field] = $values[$field];
            }
        }

        return Volumes::for($app_instance)->assign($volume->name, $writes);
    }

    /**
     * Puts back what apply() gave.
     *
     * @param  array<string, array{value: mixed}|null>  $before
     */
    public static function restore(AppInstance $app_instance, array $before): void
    {
        Volumes::for($app_instance)->restore($before);
    }
}
