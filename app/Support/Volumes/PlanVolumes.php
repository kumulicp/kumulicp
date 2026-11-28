<?php

namespace App\Support\Volumes;

use App\AppPlan;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;

/**
 * The admin's form for the volumes of a plan: what each volume is given when an app on the plan does not say.
 *
 * A plan's value is a default, and a default can't change a volume that is in use (Kubernetes does not change
 * a claim's class or access mode, or a StatefulSet's claim templates, once they are made), so saving one first
 * gives each app on the plan that already uses the volume the value it has now.
 */
final class PlanVolumes
{
    private const FIELDS = ['enabled', 'size', 'storage_class', 'access_mode'];

    /**
     * @return array<string, array<string, mixed>> the profile's definitions, by name
     */
    public static function definitions(AppPlan $plan): array
    {
        return Application::profileFor($plan)->volumes();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function fields(AppPlan $plan): array
    {
        $fields = [];

        foreach (self::definitions($plan) as $name => $definition) {
            $fields[] = [
                'name' => $name,
                'label' => $definition['label'] ?? $name,
                'optional' => (bool) ($definition['optional'] ?? false),
                'follows_quota' => ($definition['size'] ?? null) === 'quota',
                'own' => Arr::only($plan->setting("volumes.{$name}", []) ?? [], self::FIELDS),
                'effective' => [
                    'enabled' => (bool) ($plan->setting("volumes.{$name}.enabled") ?? $definition['enabled'] ?? ! ($definition['optional'] ?? false)),
                    'size' => ($definition['size'] ?? null) === 'quota' ? null : (int) ($plan->setting("volumes.{$name}.size") ?? $definition['size']),
                    'storage_class' => (string) ($plan->setting("volumes.{$name}.storage_class") ?? $definition['storage_class'] ?? ''),
                    'access_mode' => $plan->setting("volumes.{$name}.access_mode") ?? $definition['access_mode'] ?? null,
                ],
                'access_modes' => VolumeRules::ACCESS_MODES,
            ];
        }

        return $fields;
    }

    /**
     * Every field is optional: one left blank is forgotten, and the profile's applies.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public static function rules(array $definition): array
    {
        $rules = VolumeRules::rules();

        return [
            'enabled' => ['nullable', 'boolean'],
            // A quota volume's size is the quota, and what a plan gives is its storage
            'size' => ($definition['size'] ?? null) === 'quota' ? ['prohibited'] : $rules['size'],
            'storage_class' => $rules['storage_class'],
            'access_mode' => $rules['access_mode'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values  validated, by field
     */
    public static function apply(AppPlan $plan, string $name, array $values): void
    {
        $values = Arr::only($values, self::FIELDS);
        $before = self::inUse($plan, $name);

        $settings = $plan->settings ?? [];

        foreach ($values as $field => $value) {
            $value === null ? Arr::forget($settings, "volumes.{$name}.{$field}") : Arr::set($settings, "volumes.{$name}.{$field}", $value);
        }

        $plan->settings = $settings;
        $plan->save();

        self::pin($plan, $name, $before);
    }

    /**
     * What each app on the plan that uses the volume has of it now.
     *
     * @return array<int, array<string, mixed>> by app instance id
     */
    private static function inUse(AppPlan $plan, string $name): array
    {
        $found = [];

        foreach ($plan->subscribers()->get() as $app_instance) {
            $volumes = Volumes::for($app_instance);

            if ($volumes->has($name) && VolumesForm::locked($volumes->get($name))) {
                $volume = $volumes->get($name);
                $found[$app_instance->id] = [
                    'enabled' => $volume->enabled(),
                    'size' => $volume->followsQuota() ? null : $volume->size(),
                    'storage_class' => $volume->storageClass(),
                    'access_mode' => $volume->accessMode(),
                ];
            }
        }

        return $found;
    }

    /**
     * Gives the app the value it had, for each field the plan's change would have moved.
     *
     * @param  array<int, array<string, mixed>>  $before
     */
    private static function pin(AppPlan $plan, string $name, array $before): void
    {
        foreach ($plan->subscribers()->whereIn('id', array_keys($before))->get() as $app_instance) {
            $volumes = Volumes::for($app_instance);
            $volume = $volumes->get($name);
            $now = [
                'enabled' => $volume->enabled(),
                'size' => $volume->followsQuota() ? null : $volume->size(),
                'storage_class' => $volume->storageClass(),
                'access_mode' => $volume->accessMode(),
            ];

            $pins = [];

            foreach ($before[$app_instance->id] as $field => $was) {
                if ($was !== null && $was !== $now[$field]) {
                    $pins[$field] = $was;
                }
            }

            if ($pins) {
                $volumes->assign($name, $pins);
            }
        }
    }
}
