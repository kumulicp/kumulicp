<?php

namespace App\Support\Volumes;

use App\AppInstance;
use Illuminate\Support\Arr;

/**
 * One volume of an app instance, as it is now. What it says is read when it is asked, so it is
 * never out of date after Volumes::assign().
 *
 * A field is the instance's own, else the plan's, else the profile's, the way a configuration is
 * (AppInstanceService::configuration()). A claim is the instance's alone: it is a fact about one
 * instance's volume, never a default.
 */
final class Volume
{
    /**
     * @param  array<string, mixed>  $definition  what the profile says (AppProfile::$volumes)
     */
    public function __construct(
        private Volumes $volumes,
        private AppInstance $app_instance,
        public readonly string $name,
        private array $definition,
    ) {}

    /** The key of the translation of its name */
    public function label(): string
    {
        return $this->definition['label'] ?? "admin.volumes.{$this->name}";
    }

    /** The app can do without it, so it is off until it is turned on */
    public function optional(): bool
    {
        return (bool) ($this->definition['optional'] ?? false);
    }

    /** It follows what the subscription gives the app, rather than being a size of its own */
    public function followsQuota(): bool
    {
        return $this->definition['size'] === 'quota';
    }

    /** It can be given a claim that already exists */
    public function takesClaim(): bool
    {
        return (bool) ($this->definition['claim'] ?? false);
    }

    public function enabled(): bool
    {
        return (bool) ($this->own('enabled') ?? $this->plan('enabled') ?? $this->definition['enabled'] ?? ! $this->optional());
    }

    /**
     * The size, in Gi, the volume is made with. It writes nothing, so a page or a fingerprint can ask.
     *
     * One with a size of its own is the instance's, else the plan's, else the profile's. One that follows the
     * quota is the quota, which only ever grows: a claim can't be made smaller, so the largest size it has been
     * given is kept (see grow()). One that is sized by what it holds (sizedByUsage()) is made with what the app is
     * guaranteed instead, and CheckVolumeUsage grows it from there, so what it has been given is the larger of that
     * and the size it has been grown to. A chart given the storage of its release (a shared app's) is that, and keeps nothing.
     */
    public function size(): int
    {
        if (! $this->followsQuota()) {
            return max(1, (int) ($this->own('size') ?? $this->plan('size') ?? $this->definition['size']));
        }

        if ($release_storage = $this->volumes->releaseStorage()) {
            return $release_storage;
        }

        $made_with = $this->sizedByUsage() ? min($this->volumes->quota(), $this->volumes->floor()) : $this->volumes->quota();

        return max(1, (int) $this->own('size'), $made_with);
    }

    /**
     * How a volume that follows the quota is sized: `usage`, by what it holds, or `quota`, by what the subscription
     * allows (docs/volume-sizing-plan.md). The volume's own, else the plan's, else the web server's (`volume_sizing`),
     * else the config's: `quota` until a server is moved to `usage`.
     */
    public function sizing(): string
    {
        $server_settings = $this->app_instance->web_server?->server?->settings;
        $mode = $this->own('sizing') ?? $this->plan('sizing') ?? (is_array($server_settings) ? ($server_settings['volume_sizing'] ?? null) : null) ?? config('volumes.sizing', 'quota');

        return $mode === 'usage' ? 'usage' : 'quota';
    }

    /**
     * Made with what the app is guaranteed and grown as it is used. Only one that follows the quota, and only while
     * it is not an old one: a volume that was made, and has no size of its own, was made before the sizes were kept,
     * and asking for less than its claim has would fail its release.
     */
    public function sizedByUsage(): bool
    {
        return $this->followsQuota() && $this->sizing() === 'usage' && ($this->own('size') !== null || $this->madeAt() === null);
    }

    /**
     * The size, as size(), for a chart that renders a release: a volume that follows the quota keeps the
     * largest size it has been given, so the next release does not make it smaller when the quota is.
     */
    public function grow(): int
    {
        $size = $this->size();

        if ($this->followsQuota() && ! $this->volumes->releaseStorage() && $size > (int) $this->own('size') && $this->volumes->quota() > 0) {
            $this->volumes->assign($this->name, ['size' => $size]);
        }

        return $size;
    }

    /**
     * What the next release gives this volume, when that is more than the last one did: the quota has grown
     * (new users, a bigger plan) and the claim has not caught up. A volume sized by what it holds is grown as it
     * fills, not by a release; and one that has not been released with a size has nothing to be behind.
     */
    public function behind(): ?int
    {
        if (! $this->followsQuota() || ! $this->enabled() || $this->volumes->releaseStorage() || $this->sizedByUsage()) {
            return null;
        }

        $given = (int) $this->own('size');

        if ($given <= 0 || $this->volumes->quota() <= 0) {
            return null;
        }

        $size = $this->size();

        return $size > $given ? $size : null;
    }

    public function storageClass(): string
    {
        return (string) ($this->own('storage_class') ?? $this->plan('storage_class') ?? $this->definition['storage_class'] ?? '');
    }

    public function accessMode(): ?string
    {
        $mode = $this->own('access_mode') ?? $this->plan('access_mode') ?? $this->definition['access_mode'] ?? null;

        return $mode === null ? null : (string) $mode;
    }

    /**
     * The claim that exists, that was chosen for the volume: only the instance's, and only for a volume
     * that takes one.
     */
    public function claim(): ?string
    {
        if (! $this->takesClaim()) {
            return null;
        }

        $claim = $this->own('claim');

        return filled($claim) ? (string) $claim : null;
    }

    /** When a release was first started with it on (ClaimGrowth::made()), if one was */
    public function madeAt(): ?string
    {
        $made = $this->own('made_at');

        return is_string($made) && $made !== '' ? $made : null;
    }

    /** When CheckVolumeUsage last read how full it is, if it has */
    public function measuredAt(): ?string
    {
        $measured = $this->own('measured_at');

        return is_string($measured) && $measured !== '' ? $measured : null;
    }

    // A null is not set: what the plan or the profile say applies
    private function own(string $field): mixed
    {
        return Arr::get($this->app_instance->settings ?? [], "volumes.{$this->name}.{$field}");
    }

    private function plan(string $field): mixed
    {
        return $this->app_instance->plan?->setting("volumes.{$this->name}.{$field}");
    }
}
