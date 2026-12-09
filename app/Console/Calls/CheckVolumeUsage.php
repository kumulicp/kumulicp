<?php

namespace App\Console\Calls;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeClaims;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeUsage;
use App\Notifications\VolumeGrowthStuck;
use App\Organization;
use App\Server;
use App\Support\Facades\Application;
use App\Support\SettingsSnapshot;
use App\Support\Volumes\VolumeSizing;
use App\Support\Volumes\Volumes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notes how full each app's volumes are, and grows the ones that are filling up (docs/volume-sizing-plan.md,
 * phases 1 and 2). It reads what the kubelets say and keeps it on the volume (`used_gi`, and `measured_at`)
 * for the admin's page. A volume that follows the quota whose claim is running short of free space, or is
 * below what the app is guaranteed, is asked to be bigger while the app runs (VolumeSizing), never past what
 * the subscription allows. Nothing here makes a volume smaller or changes what a release is given.
 *
 * A server that does not answer, or does not allow the read, is logged and left: the others go on. A volume
 * that is not found among what the nodes report (the app is stopped, or its storage class is not measured)
 * keeps what it had, and `measured_at` says how old that is. What kept a volume from being read is kept on it
 * too (`usage_problem`), for the admin's page, and goes when it is read.
 */
class CheckVolumeUsage
{
    public function __invoke(): void
    {
        foreach (Server::whereIn('interface', ['kubernetes', 'rancher'])->get() as $server) {
            try {
                $this->server($server);
            } catch (Throwable $exception) {
                Log::warning("Could not read the volume usage of server {$server->id}: {$exception->getMessage()}");
            }
        }
    }

    /**
     * @return int how many volumes were measured
     */
    public function server(Server $server): int
    {
        $instances = AppInstance::query()->active()
            ->whereHas('web_server', fn ($query) => $query->where('server_id', $server->id))
            ->with('organization')
            ->get()
            ->filter(fn (AppInstance $app_instance) => $app_instance->usesOwnResources() && ! $app_instance->livesInParentVolume());

        if ($instances->isEmpty()) {
            return 0;
        }

        $reader = VolumeUsage::forServer($server);

        try {
            $usage = $reader->collect();
        } catch (Throwable $exception) {
            foreach ($instances as $app_instance) {
                $this->unreadable($app_instance);
            }

            throw $exception;
        }

        foreach ($reader->errors as $node => $error) {
            Log::warning("Could not read the volume usage of node {$node} of server {$server->id}: {$error}");
        }

        $measured = 0;

        foreach ($instances as $app_instance) {
            try {
                $measured += $this->instance($app_instance, $reader, $usage);
            } catch (Throwable $exception) {
                Log::warning("Could not read the volume usage of app instance {$app_instance->id}: {$exception->getMessage()}");
            }
        }

        return $measured;
    }

    /**
     * @param  array<string, array{used_bytes: int, capacity_bytes: int}>  $usage  by namespace/claim
     */
    private function instance(AppInstance $app_instance, VolumeUsage $reader, array $usage): int
    {
        $chart = VolumeClaims::chartFor($app_instance);

        if (! $chart) {
            return 0;
        }

        $namespace = $chart->namespace();
        $volumes = Volumes::for($app_instance);
        $claims = (new VolumeClaims($reader->api()))->resolve($volumes, $namespace, (string) $chart->chartName());
        $writes = [];
        $problems = [];

        foreach ($claims as $name => $claim) {
            if ($claim === null) {
                $problems[$name] = __('admin.volumes.usage_claim_unknown');

                continue;
            }

            if (! isset($usage["{$namespace}/{$claim}"])) {
                // With a node that did not answer, the claim may be on it
                $problems[$name] = $reader->errors ? __('admin.volumes.usage_unreadable') : __('admin.volumes.usage_not_reported');

                continue;
            }

            $problems[$name] = null;

            $writes["volumes.{$name}.".ClaimGrowth::USED] = VolumeUsage::gibibytes($usage["{$namespace}/{$claim}"]['used_bytes']);
            $writes["volumes.{$name}.".ClaimGrowth::MEASURED_AT] = now()->toIso8601String();
        }

        $this->note($app_instance, $problems, $writes);

        if ($writes) {
            $this->grow($app_instance, $reader, $volumes, $claims, $namespace, $writes);
        }

        $this->unmeasured($app_instance, $reader, $volumes, $claims, $namespace);

        return intdiv(count($writes), 2);
    }

    /**
     * @param  array<string, string|null>  $claims  by volume
     * @param  array<string, mixed>  $writes  what was just kept: `volumes.<name>.used_gi` is how full each is
     */
    private function grow(AppInstance $app_instance, VolumeUsage $reader, Volumes $volumes, array $claims, string $namespace, array $writes): void
    {
        $storage = Application::instance($app_instance)->storage();
        $floor = $storage->guaranteedStorage();
        $ceiling = $storage->calculateTotalAppStorage();
        $growth = new ClaimGrowth($app_instance->organization, $app_instance->web_server, $reader->api());
        $sizing = VolumeSizing::fromConfig();

        foreach ($claims as $name => $claim) {
            $used = $writes["volumes.{$name}.".ClaimGrowth::USED] ?? null;

            // Only a volume that follows the quota: the others have the size they were given
            if ($claim === null || $used === null || ! $volumes->get($name)->followsQuota()) {
                continue;
            }

            $found = $growth->find($claim, $namespace);
            $provisioned = $found === null ? 0 : (int) ClaimGrowth::requested($found);
            $target = $found === null ? null : $sizing->target($used, $provisioned, $floor, $ceiling);
            $problem = null;

            if ($target !== null) {
                // What a release is given is kept first, so that one that comes before the claim is grown is not asked
                // to make it smaller, which a claim can't be; and put back when the cluster does not take the size
                $before = SettingsSnapshot::apply($app_instance, ["volumes.{$name}.size" => $target]);

                if (! $growth->resize($app_instance, $name, $claim, $target, $namespace)) {
                    SettingsSnapshot::restore($app_instance, $before);
                    $problem = 'refused';
                }
            } elseif ($found !== null && $sizing->low($used, $provisioned)) {
                // Low on space, and what the subscription allows is what it has
                $problem = 'at_ceiling';
            }

            $this->stuck($app_instance, $name, $problem, $provisioned);
        }
    }

    /**
     * Keeps whether a volume that is low on space could not be grown, and says so to the admins when it first
     * could not, or could not for another reason: not on every check, which is every 15 minutes.
     */
    private function stuck(AppInstance $app_instance, string $name, ?string $problem, int $provisioned): void
    {
        $path = "volumes.{$name}.".ClaimGrowth::GROWTH_PROBLEM;
        $before = $app_instance->setting($path);

        // The claim's size, for a volume the chart made, which no release has looked at
        $capacity = $provisioned > 0 && ! $app_instance->setting("volumes.{$name}.claim") && $app_instance->setting("volumes.{$name}.".ClaimGrowth::CAPACITY) !== $provisioned;

        if ($before === $problem && ! $capacity) {
            return;
        }

        SettingsSnapshot::apply($app_instance, [
            $path => $problem,
            ...($capacity ? ["volumes.{$name}.".ClaimGrowth::CAPACITY => $provisioned] : []),
        ]);

        if ($problem !== null && $problem !== $before) {
            try {
                Organization::where('type', 'superaccount')->first()?->notifyAdmins(new VolumeGrowthStuck($app_instance, $name, $problem));
            } catch (Throwable $exception) {
                // A notification that can't be sent must not stop the others being looked at
                report($exception);
            }
        }
    }

    /**
     * A volume that is sized by what it holds, and has been running a while with nothing read of it (its storage
     * class does not report it), would never be grown: it is given what the subscription allows, as it would have
     * been, and says so.
     *
     * @param  array<string, string|null>  $claims  by volume
     */
    private function unmeasured(AppInstance $app_instance, VolumeUsage $reader, Volumes $volumes, array $claims, string $namespace): void
    {
        $after = now()->subMinutes((int) config('volumes.unmeasured_after_minutes', 120));
        $problem = __('admin.volumes.usage_unmeasured');
        $ceiling = null;

        foreach ($volumes->all() as $name => $volume) {
            $made = $volume->madeAt();

            if (! $volume->enabled() || ! $volume->sizedByUsage() || $volume->measuredAt() !== null || ! $made || Carbon::parse($made)->gt($after)) {
                continue;
            }

            $ceiling ??= Application::instance($app_instance)->storage()->calculateTotalAppStorage();
            // Never less than it was grown to: a claim can't be made smaller
            $size = max($ceiling, (int) $app_instance->setting("volumes.{$name}.size"));

            // Done: it has what is allowed, and has said so
            if ((int) $app_instance->setting("volumes.{$name}.size") >= $size && $app_instance->setting("volumes.{$name}.claim_problem") === $problem) {
                continue;
            }

            $before = SettingsSnapshot::apply($app_instance, ["volumes.{$name}.size" => $size]);
            $claim = $claims[$name] ?? null;

            if ($claim === null || ! (new ClaimGrowth($app_instance->organization, $app_instance->web_server, $reader->api()))->resize($app_instance, $name, $claim, $size, $namespace)) {
                SettingsSnapshot::restore($app_instance, $before);
            }

            SettingsSnapshot::apply($app_instance, ["volumes.{$name}.claim_problem" => $problem]);
        }
    }

    /**
     * Every enabled volume of an instance, when the nodes could not be read at all.
     */
    private function unreadable(AppInstance $app_instance): void
    {
        try {
            $names = array_keys(array_filter(Volumes::for($app_instance)->all(), fn ($volume) => $volume->enabled()));
            $this->note($app_instance, array_fill_keys($names, __('admin.volumes.usage_unreadable')));
        } catch (Throwable $exception) {
            Log::warning("Could not note the volume usage problem of app instance {$app_instance->id}: {$exception->getMessage()}");
        }
    }

    /**
     * Keeps what was read, and what kept a volume from being read: written only when it is not what the
     * volume has, so that a problem that stays does not make a write every time.
     *
     * @param  array<string, string|null>  $problems  by volume: null for one that was read
     * @param  array<string, mixed>  $writes  path => value
     */
    private function note(AppInstance $app_instance, array $problems, array $writes = []): void
    {
        foreach ($problems as $name => $problem) {
            $path = "volumes.{$name}.".ClaimGrowth::USAGE_PROBLEM;

            if ($app_instance->setting($path) !== $problem) {
                $writes[$path] = $problem;
            }
        }

        if ($writes) {
            SettingsSnapshot::apply($app_instance, $writes);
        }
    }
}
