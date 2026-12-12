<?php

namespace App\Integrations\ServerManagers\Kubernetes\API;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\Kubernetes;
use App\Support\SettingsSnapshot;
use App\Support\Volumes\Volumes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Grows a claim that exists, which a chart given it does not (docs/volumes-and-settings-plan.md, R4). A chart
 * that is told to use an existing claim makes no claim of its own, so the size it is given is not used by
 * anything: without this, the quota and the volume's size grow and the claim stays the size it was.
 *
 * Before a release, for each enabled volume with a claim: the claim is looked up, and when the volume should be
 * bigger than it asks for, it is asked for more (never less). A claim that isn't there is not made, and one that
 * can't grow (its class does not allow expansion) is not a failure of the release. What was found is kept on the
 * volume (`claim_capacity`, in Gi, and `claim_problem`), for the app's page; neither is part of the fingerprint.
 */
class ClaimGrowth extends Kubernetes
{
    public const CAPACITY = 'claim_capacity';

    public const PROBLEM = 'claim_problem';

    /** When a release was first started with the volume on: from then, the volume is in use (VolumesForm::locked()) */
    public const MADE_AT = 'made_at';

    /** How much the volume holds, in Gi, and when that was read (CheckVolumeUsage) */
    public const USED = 'used_gi';

    public const MEASURED_AT = 'measured_at';

    /** Why a volume that is low on space was not grown (`at_ceiling`, `refused`): gone when it has room, or is grown */
    public const GROWTH_PROBLEM = 'growth_problem';

    /** Why it could not be read, for the admin's page: gone when it is */
    public const USAGE_PROBLEM = 'usage_problem';

    /** What is kept on a volume about what happened to it, and not what it is to be given */
    public const OBSERVED = [self::CAPACITY, self::PROBLEM, self::MADE_AT, self::USED, self::MEASURED_AT, self::USAGE_PROBLEM, self::GROWTH_PROBLEM];

    /**
     * The claim, as the cluster has it, or null when it isn't there.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $claim, string $namespace): ?array
    {
        $found = $this->api()->get('v1', 'PersistentVolumeClaim', $claim, $namespace);

        return $found['success'] && is_array($found['data'] ?? null) ? $found['data'] : null;
    }

    /**
     * Notes, for each volume the release is started with on, that it is made from now, the first time.
     */
    public static function made(AppInstance $app_instance): void
    {
        if (! $app_instance->exists) {
            return;
        }

        $writes = [];

        foreach (Volumes::for($app_instance)->all() as $name => $volume) {
            if ($volume->enabled() && ! $volume->madeAt()) {
                $writes["volumes.{$name}.".self::MADE_AT] = now()->toIso8601String();
            }
        }

        if ($writes) {
            SettingsSnapshot::apply($app_instance, $writes);
        }
    }

    public function grow(AppInstance $app_instance, string $namespace, ?int $storage = null): void
    {
        foreach (Volumes::for($app_instance, $storage)->all() as $name => $volume) {
            if (! $volume->enabled() || ! ($claim = $volume->claim())) {
                continue;
            }

            try {
                $this->resize($app_instance, $name, $claim, $volume->size(), $namespace);
            } catch (Throwable $exception) {
                $this->record($app_instance, $name, null, $exception->getMessage());
            }
        }
    }

    /**
     * Asks for the claim to be at least this big, never smaller, and notes what it found on the volume.
     *
     * @return bool whether the claim now asks for at least $size: false when it is not there, is refused, or says nothing of its size
     */
    public function resize(AppInstance $app_instance, string $name, string $claim, int $size, string $namespace): bool
    {
        $found = $this->find($claim, $namespace);

        if ($found === null) {
            $this->record($app_instance, $name, null, __('admin.volumes.claim_missing', ['claim' => $claim, 'namespace' => $namespace]));

            return false;
        }

        $requested = self::requested($found);
        $capacity = self::gibibytes(Arr::get($found, 'status.capacity.storage')) ?? $requested;

        if ($requested !== null && $size > $requested) {
            // The claim's own spec goes back with the new size. Rancher's client replaces a manifest's top-level keys
            // with a PUT, so a spec of only the size would clear the access modes, volume and class, which a claim
            // can't change once it is made (and the API refuses).
            $spec = array_replace_recursive((array) Arr::get($found, 'spec', []), ['resources' => ['requests' => ['storage' => "{$size}Gi"]]]);

            $result = $this->api()->apply([
                'apiVersion' => 'v1',
                'kind' => 'PersistentVolumeClaim',
                'metadata' => ['name' => $claim, 'namespace' => $namespace],
                'spec' => $spec,
            ], $namespace);

            if (! $result['success']) {
                Log::warning("Could not grow the claim {$claim} of app instance {$app_instance->id} to {$size}Gi", ['error' => $result['error'] ?? null]);
                $this->record($app_instance, $name, $capacity, __('admin.volumes.claim_not_grown', ['claim' => $claim, 'size' => $size]));

                return false;
            }
        }

        $this->record($app_instance, $name, $capacity, null);

        return $requested !== null;
    }

    /** What the claim has now, in Gi, as the cluster has it: 0 when it says nothing of that */
    public static function capacity(array $claim): int
    {
        return self::gibibytes(Arr::get($claim, 'status.capacity.storage')) ?? 0;
    }

    /** Whether the volume is grown and only its filesystem is left, which is done when an app mounts it */
    public static function awaitsFilesystem(array $claim): bool
    {
        return collect((array) Arr::get($claim, 'status.conditions', []))
            ->contains(fn ($condition) => ($condition['type'] ?? null) === 'FileSystemResizePending' && ($condition['status'] ?? null) === 'True');
    }

    /** What the claim asks for, in Gi, as the cluster has it */
    public static function requested(array $claim): ?int
    {
        return self::gibibytes(Arr::get($claim, 'spec.resources.requests.storage'));
    }

    private function record(AppInstance $app_instance, string $name, ?int $capacity, ?string $problem): void
    {
        SettingsSnapshot::apply($app_instance, [
            "volumes.{$name}.".self::CAPACITY => $capacity,
            "volumes.{$name}.".self::PROBLEM => $problem,
        ]);
    }

    /** A quantity such as `20Gi`, `20G` or a number of bytes, in whole Gi rounded down; null when it is not one */
    public static function gibibytes(mixed $quantity): ?int
    {
        if (! is_string($quantity) && ! is_int($quantity)) {
            return null;
        }

        if (! preg_match('/^(\d+(?:\.\d+)?)(Ki|Mi|Gi|Ti|k|K|M|G|T)?$/', (string) $quantity, $match)) {
            return null;
        }

        $units = ['Ki' => 1024, 'Mi' => 1024 ** 2, 'Gi' => 1024 ** 3, 'Ti' => 1024 ** 4, 'k' => 1000, 'K' => 1000, 'M' => 1000 ** 2, 'G' => 1000 ** 3, 'T' => 1000 ** 4];

        return (int) floor((float) $match[1] * ($units[$match[2] ?? ''] ?? 1) / 1024 ** 3);
    }
}
