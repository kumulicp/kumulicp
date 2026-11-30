<?php

namespace App\Integrations\ServerManagers\Kubernetes\API;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\Charts\HelmChart;
use App\Integrations\ServerManagers\Kubernetes\Kubernetes;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Yaml\Yaml;

/**
 * Installs/upgrades/removes app releases. install/upgrade/uninstall start
 * an in-cluster Job (see HelmInstaller) under the per-namespace
 * kumulicp-helm-installer identity, since those are the operations that
 * touch whatever arbitrary resource kinds a chart's subcharts create --
 * HelmInstaller returns as soon as the Job is accepted, it does not wait
 * for the install itself to finish (see its class docblock for why).
 * Actual completion is tracked separately via isActive(), on the normal
 * task-completion polling schedule (ApplicationUpgrade::complete() etc).
 * Read-only/Helm's-own-bookkeeping operations (retrieve, isActive,
 * deleteStuckReleaseSecrets) read Helm's release Secrets straight from the
 * Kubernetes API under kumulicp-deployer (see HelmReleases), so no cluster
 * tooling is needed where this app runs. Reuses the
 * same Chart value-array builders Rancher uses (NextcloudChart,
 * WordpressChart, CiviCRMStandaloneChart, ...).
 */
class Application extends Kubernetes
{
    public function create(AppInstance $app_instance, HelmChart $chart)
    {
        return $this->installOrUpgrade($app_instance, $chart);
    }

    public function update(AppInstance $app_instance, HelmChart $chart)
    {
        return $this->installOrUpgrade($app_instance, $chart);
    }

    protected function installOrUpgrade(AppInstance $app_instance, HelmChart $chart): array
    {
        $app = $app_instance->application;
        $namespace = $chart->namespace();
        $release_name = $chart->chartName();

        [$chart_ref, $repo_args, $secret_env] = $this->chartReference($chart);

        // values() fills $chart->secrets() as a side effect, so the Secret is
        // only applied after the values are built, and before the install Job
        // that references it starts.
        $values_yaml = Yaml::dump($chart->valuesWithAdditionalConfigs(), 10);

        $secret_result = $this->secret()->applyStore($chart->secrets());

        if ($secret_result['status'] !== 'success') {
            return ['status' => 'failed', 'response' => $secret_result['response']];
        }

        $this->growClaims($app_instance, $chart);

        $subcommand = array_merge(['upgrade', '--install', $release_name, $chart_ref], $repo_args);

        if ($version = $chart->helmChartVersion()) {
            array_push($subcommand, '--version', $version);
        }

        array_push($subcommand, '-f', '/values/values.yaml', '--wait', '--timeout', '720s');

        $result = $this->helmInstaller()->create($namespace, $release_name, $subcommand, $values_yaml, $secret_env);

        Log::info(__('messages.api.rancher.log.app_created', ['app' => $app->name, 'organization' => $this->organization->name]), ['organization_id' => $this->organization->id]);

        if (! $result['success']) {
            return ['status' => 'failed', 'response' => $result['error']];
        }

        ClaimGrowth::made($app_instance);

        return ['status' => 'success', 'response' => $result['output']];
    }

    /**
     * A claim the chart is given is not made by it, so the chart can't grow it: it is grown here, before the
     * release, when the volume should be bigger (ClaimGrowth). It never fails the release.
     */
    protected function growClaims(AppInstance $app_instance, HelmChart $chart): void
    {
        try {
            (new ClaimGrowth($this->organization, $this->org_server, $this->api()))->grow($app_instance, $chart->namespace(), $chart->app_storage);
        } catch (\Throwable $exception) {
            Log::warning("Could not check the claims of app instance {$app_instance->id}: {$exception->getMessage()}");
        }
    }

    public function retrieve(AppInstance $app_instance, HelmChart $chart)
    {
        $namespace = $chart->namespace();
        $release_name = $chart->chartName();

        $result = $this->helmReleases()->values($release_name, $namespace);

        Log::info(__('messages.api.rancher.log.app_retrieved', ['app' => $app_instance->name, 'organization' => $this->organization->name]), ['organization_id' => $this->organization->id]);

        return [
            'status' => $result['success'] ? 'success' : 'failed',
            'response' => $result['success'] ? $result['values'] : $result['error'],
        ];
    }

    public function remove(AppInstance $app_instance, HelmChart $chart)
    {
        $namespace = $chart->namespace();
        $release_name = $chart->chartName();

        $result = $this->helmInstaller()->create($namespace, $release_name, ['uninstall', $release_name, '--ignore-not-found']);

        if (! $result['success']) {
            return ['status' => 'failed', 'response' => $result['error']];
        }

        $this->secret()->removeStore($chart->secrets());

        Log::info(__('messages.api.rancher.log.app_deleted', ['app' => $app_instance->name, 'organization' => $this->organization->name]), ['organization_id' => $this->organization->id]);

        return ['status' => 'success', 'response' => $result['output']];
    }

    public function isActive(AppInstance $app_instance, HelmChart $chart): int
    {
        $namespace = $chart->namespace();
        $release_name = $chart->chartName();

        return $this->state($this->releaseStatus($release_name, $namespace));
    }

    // The release's Helm status ('deployed', 'pending-install', ...), or null if it doesn't exist.
    protected function releaseStatus(string $release_name, string $namespace): ?string
    {
        return $this->helmReleases()->status($release_name, $namespace);
    }

    // Maps a release status onto non existant (0), active (1), transitioning (2) or failed (3).
    protected function state(?string $release_status): int
    {
        return match ($release_status) {
            'deployed' => 1,
            'pending-install', 'pending-upgrade', 'pending-rollback', 'uninstalling' => 2,
            'failed' => 3,
            default => 0,
        };
    }

    /**
     * Deletes the release's Helm secret revision(s) currently stuck in a
     * pending-* state -- e.g. because the process running `helm upgrade
     * --wait` was killed (container restart) before it could write the
     * final deployed/failed status back. Helm refuses any further
     * operation on a release while its latest revision reads pending-*, so
     * without this it's stuck forever; deleting just that revision's
     * secret (not the underlying k8s resources) makes the release read as
     * "not found" again, which installOrUpgrade() already treats as a
     * fresh install to fall back to.
     */
    public function deleteStuckReleaseSecrets(HelmChart $chart): void
    {
        $namespace = $chart->namespace();
        $release_name = $chart->chartName();

        foreach ($this->helmReleases()->pendingSecretNames($release_name, $namespace) as $name) {
            $this->api()->delete('v1', 'Secret', $name, $namespace);
        }
    }

    // AppVersion::helmRepo() (the chart's repository) holds the chart repository
    // location for this driver — a plain https URL, or an oci:// reference.
    // (For Rancher it instead holds a pre-registered ClusterRepo name; both
    // interpretations are compatible since it's a per-version, admin-set field.)
    //
    // Returns [$chart_ref, $repo_args, $secret_env]. $secret_env is a
    // name => value map materialized as a Kubernetes Secret and injected
    // into the install Job as env vars (see HelmInstallJob) -- credentials
    // never go into $repo_args/Job args, since those are visible via
    // the Pod's spec. The helm-runner image's entrypoint reads
    // OCI_REGISTRY_HOST/OCI_USERNAME/OCI_PASSWORD to `helm registry login`
    // before the main command, or HELM_REPO_USERNAME/HELM_REPO_PASSWORD to
    // append --username/--password for classic repos.
    protected function chartReference(HelmChart $chart): array
    {
        $chart_name = $chart->helmChartName();
        $repo = $chart->helmRepo();
        $secret = $chart->helmRepoSecret();

        if ($repo && str_starts_with($repo, 'oci://')) {
            $chart_ref = rtrim($repo, '/').'/'.$chart_name;
            $host = parse_url($repo, PHP_URL_HOST) ?: '';
            if ($port = parse_url($repo, PHP_URL_PORT)) {
                $host .= ":{$port}";
            }

            $secret_env = $secret ? [
                'OCI_REGISTRY_HOST' => $host,
                'OCI_USERNAME' => $secret->username,
                'OCI_PASSWORD' => $secret->password,
            ] : null;

            return [$chart_ref, [], $secret_env];
        }

        if ($repo) {
            $secret_env = $secret ? [
                'HELM_REPO_USERNAME' => $secret->username,
                'HELM_REPO_PASSWORD' => $secret->password,
            ] : null;

            return [$chart_name, ['--repo', $repo], $secret_env];
        }

        return [$chart_name, [], null];
    }
}
