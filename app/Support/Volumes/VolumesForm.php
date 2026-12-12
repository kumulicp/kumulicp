<?php

namespace App\Support\Volumes;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;

/**
 * The admin's form for the volumes of one app instance: what the page shows, what it accepts and what it writes.
 *
 * A volume's settings can be given while it is being enabled, and not after. Kubernetes does not change a
 * claim's class or access mode once it is made, and does not change the claim templates of a StatefulSet at all,
 * so a release that changed them would fail. A volume that is in use is shown as it is. The one thing that may be
 * changed is which existing claim the volume that holds the files uses, and only while the app can be released.
 */
final class VolumesForm
{
    /**
     * Settings can be given only to a volume that is not in use yet: one that is on, or that a release has made.
     * One that was made and turned off can still have its claim there (a StatefulSet's are kept when it is
     * deleted), which would be used as it is.
     */
    public static function locked(Volume $volume): bool
    {
        return $volume->enabled() || $volume->madeAt() !== null;
    }

    /** The claim can be changed for the volume that takes one, while it is in use and the app is not being worked on */
    public static function canChangeClaim(AppInstance $app_instance, Volume $volume): bool
    {
        return $volume->takesClaim() && $volume->enabled() && $app_instance->status === 'active';
    }

    /**
     * How a volume that follows the quota is sized can be changed while it is in use, when the app is not being
     * worked on: it changes what the next release gives it, and does not touch the claim as it is.
     */
    public static function canChangeSizing(AppInstance $app_instance, Volume $volume): bool
    {
        return $volume->followsQuota() && $volume->enabled() && $app_instance->status === 'active';
    }

    /**
     * The size an admin can have the volume made with its app stopped, or null when that is not on offer: the app is
     * active, the volume follows the quota and is low on space, and the cluster refused to grow the claim while it
     * ran (CheckVolumeUsage), which is what a storage class that can only be expanded detached does. The size is what
     * the growth would have been given: not worked out again from anything but what was read of the volume then.
     */
    public static function resizeOffline(AppInstance $app_instance, string $name, Volume $volume, ?int $ceiling = null): ?int
    {
        if (! self::canChangeSizing($app_instance, $volume) || self::resizing($app_instance)) {
            return null;
        }

        $used = Arr::get($app_instance->settings ?? [], "volumes.{$name}.".ClaimGrowth::USED);
        $capacity = (int) Arr::get($app_instance->settings ?? [], "volumes.{$name}.".ClaimGrowth::CAPACITY);

        if (Arr::get($app_instance->settings ?? [], "volumes.{$name}.".ClaimGrowth::GROWTH_PROBLEM) !== 'refused' || $used === null || $capacity <= 0) {
            return null;
        }

        $storage = Application::instance($app_instance)->storage();

        return VolumeSizing::fromConfig()->target((float) $used, $capacity, $storage->guaranteedStorage(), $ceiling ?? $storage->calculateTotalAppStorage());
    }

    /** Whether the app is being stopped, or has been, to resize a volume */
    private static function resizing(AppInstance $app_instance): bool
    {
        return $app_instance->tasks()->where('action_slug', 'application_volume_resize')->whereIn('status', ['pending', 'ready', 'queued', 'in_progress'])->exists();
    }

    /**
     * Why the claim can't be given to the app, or null when it can: it has to be there, in the app's namespace on
     * its web server, and bound, else the next release leaves the app's pod waiting for it.
     */
    public static function claimProblem(AppInstance $app_instance, string $claim): ?string
    {
        $org_server = $app_instance->web_server;

        // Only a cluster can be asked
        if (! $org_server || ! in_array($org_server->server?->interface, ['kubernetes', 'rancher'], true)) {
            return null;
        }

        $chart = collect((array) Application::profileFor($app_instance)->chart())->first(fn ($class) => is_string($class));
        $namespace = $chart ? (new $chart($app_instance->organization, $app_instance))->namespace() : $app_instance->organization->slug;

        try {
            $found = (new ClaimGrowth($app_instance->organization, $org_server))->find($claim, $namespace);
        } catch (\Throwable $exception) {
            return __('admin.volumes.claim_unchecked', ['claim' => $claim]);
        }

        if ($found === null) {
            return __('admin.volumes.claim_missing', ['claim' => $claim, 'namespace' => $namespace]);
        }

        if (Arr::get($found, 'status.phase') !== 'Bound') {
            return __('admin.volumes.claim_not_bound', ['claim' => $claim, 'phase' => Arr::get($found, 'status.phase', '?')]);
        }

        return null;
    }

    /**
     * What the page shows for each volume.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fields(AppInstance $app_instance, Volumes $volumes): array
    {
        $settings = $app_instance->settings ?? [];
        // What is guaranteed and what is allowed bound the size of a volume that is sized by usage. For the admin's page only
        $storage = Application::instance($app_instance)->storage();
        $guaranteed = $storage->guaranteedStorage();
        $ceiling = $storage->calculateTotalAppStorage();
        $behind = $volumes->behind();

        return collect($volumes->all())->map(fn (Volume $volume, string $name) => [
            'name' => $name,
            'label' => $volume->label(),
            'optional' => $volume->optional(),
            'follows_quota' => $volume->followsQuota(),
            // Made with what the app is guaranteed and grown as it is used, not made as big as the quota
            'sized_by_usage' => $volume->sizedByUsage(),
            'takes_claim' => $volume->takesClaim(),
            'locked' => self::locked($volume),
            'can_change_claim' => self::canChangeClaim($app_instance, $volume),
            'can_change_sizing' => self::canChangeSizing($app_instance, $volume),
            // The size it can be made with its app stopped
            'resize_offline' => self::resizeOffline($app_instance, $name, $volume, $ceiling),
            // Blank follows the plan
            'own' => Arr::only(Arr::get($settings, "volumes.{$name}", []), ['enabled', 'size', 'storage_class', 'access_mode', 'sizing']),
            'effective' => [
                'enabled' => $volume->enabled(),
                'size' => $volume->size(),
                'storage_class' => $volume->storageClass(),
                'access_mode' => $volume->accessMode(),
                'claim' => $volume->claim(),
                'sizing' => $volume->followsQuota() ? $volume->sizing() : null,
            ],
            // What the next release makes the volume, when the subscription has grown since the last one
            'growth_problem' => self::growthProblem($settings, $name, $ceiling),
            'pending_size' => $behind[$name] ?? null,
            'guaranteed_gi' => $volume->followsQuota() ? $guaranteed : null,
            'ceiling_gi' => $volume->followsQuota() ? $ceiling : null,
            // What the last release found of the claim it was given (ClaimGrowth)
            'claim_capacity' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::CAPACITY),
            'claim_problem' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::PROBLEM),
            // How full it was when CheckVolumeUsage last read it. Only the admin's page is given this
            'used_gi' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::USED),
            'measured_at' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::MEASURED_AT),
            'usage_problem' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::USAGE_PROBLEM),
            'access_modes' => VolumeRules::ACCESS_MODES,
        ])->values()->all();
    }

    /**
     * Why a volume that is low on space was not grown, as the admin reads it.
     *
     * @param  array<string, mixed>  $settings
     */
    private static function growthProblem(array $settings, string $name, int $ceiling): ?string
    {
        $code = Arr::get($settings, "volumes.{$name}.".ClaimGrowth::GROWTH_PROBLEM);

        if (! in_array($code, ['at_ceiling', 'refused'], true)) {
            return null;
        }

        return __("admin.volumes.growth_{$code}", [
            'used' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::USED, '?'),
            'size' => Arr::get($settings, "volumes.{$name}.".ClaimGrowth::CAPACITY, '?'),
            'ceiling' => $ceiling,
        ]);
    }

    /**
     * The rules for giving a volume its settings: only for one that is not in use.
     *
     * @return array<string, mixed>
     */
    public static function settingsRules(Volume $volume): array
    {
        $rules = VolumeRules::rules();

        return [
            // A volume that is not in use is being enabled: that is when its settings are given
            'enabled' => ['required', 'accepted'],
            // The quota volume's size is the quota: it is not set here, and only grows with the subscription
            'size' => $volume->followsQuota() ? ['prohibited'] : $rules['size'],
            'storage_class' => $rules['storage_class'],
            'access_mode' => $rules['access_mode'],
            // How it is sized is the quota volume's: any other has the size it was given
            'sizing' => $volume->followsQuota() ? VolumeRules::sizingRules() : ['prohibited'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function claimRules(): array
    {
        $rules = VolumeRules::rules()['claim'];

        return ['claim' => ['required', ...array_filter($rules, fn ($rule) => ! in_array($rule, ['nullable'], true) && ! str_starts_with((string) $rule, 'required_if'))]];
    }
}
