<?php

namespace App\Integrations\ServerManagers\Kubernetes\API;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\Charts\HelmChart;
use App\Integrations\ServerManagers\Kubernetes\Support\KubernetesApiClient;
use App\Support\Facades\Application;
use App\Support\Volumes\Volumes;
use Illuminate\Support\Arr;

/**
 * Which claim of the cluster is an app's volume. A volume that was given a claim has it by name. One the chart
 * makes is found among the claims of the release (the standard `app.kubernetes.io/instance` label): the
 * volume's name is in the claim's, for a volume that is not `data`, and for `data` the claim is the one that
 * has none of the other volumes' names in it. A volume is only given a claim when exactly one fits: guessing
 * would measure, and later grow, another volume's claim.
 */
final class VolumeClaims
{
    public function __construct(private KubernetesApiClient $api) {}

    /**
     * The chart an instance is released with, as VolumesForm::claimProblem() builds it.
     */
    public static function chartFor(AppInstance $app_instance): ?HelmChart
    {
        $chart = collect((array) Application::profileFor($app_instance)->chart())->first(fn ($class) => is_string($class));

        return $chart ? new $chart($app_instance->organization, $app_instance) : null;
    }

    /**
     * The claim of each enabled volume, by the volume's name: null for one that can not be told.
     *
     * @return array<string, string|null>
     */
    public function resolve(Volumes $volumes, string $namespace, string $release): array
    {
        $found = null;
        $claims = [];

        foreach ($volumes->all() as $name => $volume) {
            if (! $volume->enabled()) {
                continue;
            }

            if ($claim = $volume->claim()) {
                $claims[$name] = $claim;

                continue;
            }

            $found ??= $this->named($namespace, $release);
            $claims[$name] = self::pick($name, array_keys($volumes->all()), $found);
        }

        return $claims;
    }

    /**
     * @return array<int, string> the names of the release's claims
     */
    private function named(string $namespace, string $release): array
    {
        $listed = $this->api->list('v1', 'PersistentVolumeClaim', $namespace, "app.kubernetes.io/instance={$release}", metadata_only: true);

        return $listed['success'] ? array_values(array_filter(Arr::pluck($listed['data']['items'] ?? [], 'metadata.name'))) : [];
    }

    /**
     * @param  array<int, string>  $volume_names  every volume of the app
     * @param  array<int, string>  $claims  the release's claims
     */
    public static function pick(string $volume, array $volume_names, array $claims): ?string
    {
        $others = array_diff($volume_names, [$volume]);

        $fits = array_values(array_filter($claims, function (string $claim) use ($volume, $others) {
            if ($volume !== 'data') {
                return str_contains($claim, $volume);
            }

            foreach ($others as $other) {
                if (str_contains($claim, $other)) {
                    return false;
                }
            }

            return true;
        }));

        return count($fits) === 1 ? $fits[0] : null;
    }
}
