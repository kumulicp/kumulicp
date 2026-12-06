<?php

namespace App\Console\Calls;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeClaims;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeUsage;
use App\Server;
use App\Support\SettingsSnapshot;
use App\Support\Volumes\Volumes;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notes how full each app's volumes are (docs/volume-sizing-plan.md, phase 1). It changes nothing about how a
 * volume is sized: it reads what the kubelets say, and keeps it on the volume (`used_gi`, and `measured_at`)
 * for the admin's page, so that what a week of it shows can set the sizing's numbers.
 *
 * A server that does not answer, or does not allow the read, is logged and left: the others go on. A volume
 * that is not found among what the nodes report (the app is stopped, or its storage class is not measured)
 * keeps what it had, and `measured_at` says how old that is.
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
        $usage = $reader->collect();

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
        $claims = (new VolumeClaims($reader->api()))->resolve(Volumes::for($app_instance), $namespace, (string) $chart->chartName());
        $writes = [];

        foreach ($claims as $name => $claim) {
            if ($claim === null || ! isset($usage["{$namespace}/{$claim}"])) {
                continue;
            }

            $writes["volumes.{$name}.".ClaimGrowth::USED] = VolumeUsage::gibibytes($usage["{$namespace}/{$claim}"]['used_bytes']);
            $writes["volumes.{$name}.".ClaimGrowth::MEASURED_AT] = now()->toIso8601String();
        }

        if ($writes) {
            SettingsSnapshot::apply($app_instance, $writes);
        }

        return intdiv(count($writes), 2);
    }
}
