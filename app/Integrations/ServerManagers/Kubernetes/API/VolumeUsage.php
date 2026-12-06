<?php

namespace App\Integrations\ServerManagers\Kubernetes\API;

use App\Integrations\ServerManagers\Kubernetes\Support\KubernetesApiClient;
use App\Integrations\ServerManagers\Rancher\Support\RancherClusterCredentials;
use App\Server;
use RuntimeException;

/**
 * How full the claims of a cluster are, as the kubelets say (docs/volume-sizing-plan.md). Each node's
 * `stats/summary`, which the API server serves for it, lists the volumes mounted by its pods, and for a claim
 * the filesystem's used and total bytes. One call a node covers every organization's claims on it.
 *
 * A claim that is not mounted (its app is stopped) is not in any node's answer, and neither is one of a volume
 * the kubelet can not measure (a `hostPath` one, or a driver that does not report it): it is simply not here.
 */
final class VolumeUsage
{
    /** What could not be read of a node, by node: the others were */
    public array $errors = [];

    public function __construct(private KubernetesApiClient $api) {}

    /**
     * The cluster's own Kubernetes API for a server: through Rancher's proxy when that is how it is reached.
     */
    public static function forServer(Server $server): self
    {
        return new self($server->interface === 'rancher'
            ? new KubernetesApiClient($server, new RancherClusterCredentials($server))
            : new KubernetesApiClient($server));
    }

    public function api(): KubernetesApiClient
    {
        return $this->api;
    }

    /**
     * What every claim that is mounted holds, by `namespace/claim`. A claim mounted on several nodes is one
     * filesystem: the largest is taken.
     *
     * @return array<string, array{used_bytes: int, capacity_bytes: int}>
     *
     * @throws RuntimeException when the nodes can not be listed
     */
    public function collect(): array
    {
        $nodes = $this->api->list('v1', 'Node', metadata_only: true);

        if (! $nodes['success']) {
            throw new RuntimeException("The nodes could not be listed: {$nodes['error']}");
        }

        $claims = [];

        foreach ($nodes['data']['items'] ?? [] as $node) {
            $name = $node['metadata']['name'] ?? null;

            if (! $name) {
                continue;
            }

            $summary = $this->api->getPath('/api/v1/nodes/'.rawurlencode($name).'/proxy/stats/summary');

            if (! $summary['success']) {
                $this->errors[$name] = $summary['error'];

                continue;
            }

            foreach (self::claims($summary['data'] ?? []) as $key => $usage) {
                if (($claims[$key]['used_bytes'] ?? -1) < $usage['used_bytes']) {
                    $claims[$key] = $usage;
                }
            }
        }

        return $claims;
    }

    /**
     * The claims in a node's summary, by `namespace/claim`. A volume that is not a claim (a ConfigMap or a
     * Secret) has no `pvcRef`, and one the kubelet could not measure has no `usedBytes`.
     *
     * @param  array<string, mixed>  $summary
     * @return array<string, array{used_bytes: int, capacity_bytes: int}>
     */
    public static function claims(array $summary): array
    {
        $claims = [];

        foreach ($summary['pods'] ?? [] as $pod) {
            foreach ($pod['volume'] ?? [] as $volume) {
                $claim = $volume['pvcRef']['name'] ?? null;
                $namespace = $volume['pvcRef']['namespace'] ?? null;

                if (! $claim || ! $namespace || ! isset($volume['usedBytes'], $volume['capacityBytes'])) {
                    continue;
                }

                $claims["{$namespace}/{$claim}"] = [
                    'used_bytes' => (int) $volume['usedBytes'],
                    'capacity_bytes' => (int) $volume['capacityBytes'],
                ];
            }
        }

        return $claims;
    }

    /** In Gi, to two places: a Gi is a gibibyte, as the sizes of the volumes are */
    public static function gibibytes(int $bytes): float
    {
        return round($bytes / 1024 ** 3, 2);
    }
}
