<?php

namespace Tests\Support\Applications;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeClaims;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * What a cluster's nodes say of their volumes (the kubelet's `stats/summary`), for the tests of how full
 * the volumes are (docs/volume-sizing-plan.md).
 */
class NodeStats
{
    public static function gi(int|float $gibibytes): int
    {
        return (int) ($gibibytes * 1024 ** 3);
    }

    /**
     * @param  array<int, array<string, mixed>>  $volumes
     * @return array<string, mixed>
     */
    public static function summary(array $volumes): array
    {
        return ['node' => ['nodeName' => 'n1'], 'pods' => [['podRef' => ['name' => 'app-0', 'namespace' => 'acme'], 'volume' => $volumes]]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function claim(string $claim, int $used, int $capacity, string $namespace = 'acme'): array
    {
        return ['name' => 'data', 'usedBytes' => $used, 'capacityBytes' => $capacity, 'pvcRef' => ['name' => $claim, 'namespace' => $namespace]];
    }

    /**
     * The cluster has these nodes; a node whose summary is null is one that does not answer.
     *
     * @param  array<string, array<string, mixed>|null>  $summaries  by node
     */
    public static function fake(array $summaries): void
    {
        Http::fake(function (Request $request) use ($summaries) {
            if (preg_match('#/nodes/([^/]+)/proxy/stats/summary#', $request->url(), $match)) {
                $summary = $summaries[$match[1]] ?? null;

                return $summary === null ? Http::response(['message' => 'forbidden'], 403) : Http::response($summary);
            }

            return Http::response(['items' => array_map(fn ($name) => ['metadata' => ['name' => $name]], array_keys($summaries))]);
        });
    }

    /**
     * A Nextcloud with its data volume on, on a Kubernetes server whose cluster answers as given.
     *
     * @param  array<int, string>  $claims  the claims the release has in the cluster
     * @param  array<int, array<string, mixed>>  $measured  what the node says of each: its `claim`, `usedBytes` and `capacityBytes`
     * @param  array<string, mixed>  $volumes  the instance's own volume settings, over `data` being on
     * @param  array<string, string>  $requested  what each claim asks for, by name (30Gi when not said)
     * @param  bool  $refuse  the cluster does not allow a claim to be changed
     * @param  int  $stats_status  what the nodes answer to being asked for their volumes
     * @return array{0: AppInstance, 1: \App\Server}
     */
    public static function app(array $claims, array $measured, array $volumes = [], array $requested = [], bool $refuse = false, int $stats_status = 200): array
    {
        $app_instance = VolumeFixtures::instance('nextcloud', settings: [
            'storage_quota' => 30,
            'volumes' => ['data' => ['enabled' => true], ...$volumes],
        ]);
        $app_instance->forceFill(['status' => 'active'])->save();

        $server = $app_instance->web_server->server;
        $server->forceFill([
            'interface' => 'kubernetes',
            'address' => 'https://k8s.example.test/',
            'api_key' => 'token',
            'api_secret' => 'secret',
            'settings' => ['k8s_auth_type' => 'bearer_token'],
        ])->save();

        $namespace = VolumeClaims::chartFor($app_instance)->namespace();

        Http::fake(function (Request $request) use ($claims, $measured, $requested, $refuse, $namespace, $stats_status) {
            $url = $request->url();

            if (str_contains($url, '/proxy/stats/summary')) {
                if ($stats_status !== 200) {
                    return Http::response(['message' => 'forbidden'], $stats_status);
                }

                return Http::response(self::summary(array_map(fn ($volume) => [...$volume, 'pvcRef' => ['name' => $volume['claim'], 'namespace' => $namespace]], $measured)));
            }

            if (preg_match('#/persistentvolumeclaims/([^/?]+)#', $url, $match)) {
                if ($request->method() === 'PATCH') {
                    return $refuse ? Http::response(['message' => 'forbidden'], 403) : Http::response(self::object($match[1], $request['spec']['resources']['requests']['storage']));
                }

                return Http::response(self::object($match[1], $requested[$match[1]] ?? '30Gi'));
            }

            if (str_contains($url, '/persistentvolumeclaims')) {
                return Http::response(['items' => array_map(fn ($name) => ['metadata' => ['name' => $name]], $claims)]);
            }

            return Http::response(['items' => [['metadata' => ['name' => 'n1']]]]);
        });

        return [$app_instance, $server];
    }

    /**
     * @return array<string, mixed>
     */
    public static function object(string $claim, string $requested): array
    {
        return [
            'kind' => 'PersistentVolumeClaim',
            'metadata' => ['name' => $claim],
            'spec' => ['resources' => ['requests' => ['storage' => $requested]]],
            'status' => ['capacity' => ['storage' => $requested]],
        ];
    }
}
