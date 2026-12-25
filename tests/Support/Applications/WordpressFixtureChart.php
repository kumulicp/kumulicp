<?php

namespace Tests\Support\Applications;

use App\Integrations\ServerManagers\Kubernetes\Charts\HelmChart;
use App\Support\Facades\Application;
use App\Support\Volumes\Volumes;

class WordpressFixtureChart extends HelmChart
{
    public const VOLUME_LAYOUT = 'wordpress';

    public $chart_name = 'wordpress';

    public function values(): array
    {
        $organization = $this->organization;
        $app_instance = Application::instance($this->app_instance);
        $version = $app_instance->version;

        // The volume that holds the files, and the MariaDB's
        $volumes = Volumes::for($this->app_instance, $this->app_storage);
        $data = $volumes->get('data');

        if ($database_server = $app_instance->server('database')) {
            $database_server = $database_server->server;
        }

        // The chart reads its passwords from existing Secrets, so they never
        // appear in the values.
        $use_secrets = $this->secretsDelivered();
        $secrets = $this->secrets();

        if ($use_secrets) {
            $secrets->set('wordpress-password', $app_instance->api_password());
            $secrets->set('mariadb-password', $this->app_instance->dbPassword());
        }

        $values = [
            'affinity' => [
                'podAffinity' => [
                    'requiredDuringSchedulingIgnoredDuringExecution' => [
                        [
                            'topologyKey' => 'kubernetes.io/hostname',
                            'labelSelector' => [
                                'matchExpressions' => [
                                    [
                                        'key' => 'app.kubernetes.io/instance',
                                        'operator' => 'In',
                                        'values' => [
                                            $app_instance->setting('override.chart.wordpress.name'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'replicaCount' => $this->replicaCount(),
            'fullnameOverride' => $app_instance->setOverrideIfEmpty('chart.values.fullNameOverride', $organization->slug.'-'.$this->chartName()),
            'externalDatabase' => [
                'enabled' => $database_server ? true : false,
                'database' => $app_instance->databasename,
                'host' => $database_server ? $database_server->internal_address : '',
                'password' => $use_secrets ? '' : $this->app_instance->dbPassword(),
                'existingSecret' => $use_secrets ? $secrets->ref('mariadb-password')['name'] : '',
                'user' => $app_instance->databasename,
            ],
            'ingress' => [
                'annotations' => $app_instance->configuration('ingress-tls') ? [
                    'cert-manager.io/cluster-issuer' => $app_instance->configuration('ingress-annotation-cluster_issuer'),
                    'traefik.ingress.kubernetes.io/router.middlewares' => $app_instance->configuration('ingress-annotation-traefik_middlewares'),
                ] : [],
                'enabled' => ($this->appEnabled() && ! $this->inMaintenance() && $app_instance->configuration('ingress-enabled')), // If app is disabled, also disable ingress so it's not accessible from internet without deleting app and losing data. In maintenance mode the maintenance release serves the domain instead
                'hostname' => $app_instance->domain(),
                'tls' => $app_instance->configuration('ingress-tls'),
            ],
            'mariadb' => $this->withVolumes($app_instance->configuration('mariadb', true), ['primary' => ['mariadb', false]], $volumes),
            'persistence' => [
                'size' => $data->grow().'Gi',
                'accessModes' => array_filter([$data->accessMode()]),
                'storageClass' => $data->storageClass(),
                'enabled' => $data->enabled(),
                'existingClaim' => $data->claim() ?? '',
            ],
            'resources' => [
                'requests' => [
                    'cpu' => $app_instance->configuration('resources-requests-cpu'),
                    'memory' => $app_instance->configuration('resources-requests-memory'),
                ],
                'limits' => [
                    'cpu' => $app_instance->configuration('resources-limits-cpu'),
                    'memory' => $app_instance->configuration('resources-limits-memory'),
                ],
            ],
            'extraEnvVars' => $this->extraEnv(),
            'image' => [
                'registry' => $this->imageRegistry(),
                'pullPolicy' => $app_instance->configuration('image-pullPolicy'),
                'repository' => $version->setting('image_repo_name'),
                'tag' => $version->name,
                'pullSecrets' => $this->imagePullSecrets(),
            ],
            'updateStrategy' => [
                'type' => $app_instance->configuration('updateStrategy-type'),
            ],
            'sidecars' => $this->sidecars(),
            'wordpressBlogName' => $organization->name,
            'wordpressEmail' => $app_instance->configuration('wordpress-email'),
            'wordpressFirstName' => $app_instance->configuration('wordpress-firstname'),
            'wordpressLastName' => $app_instance->configuration('wordpress-lastname'),
            'wordpressPassword' => $use_secrets ? '' : $app_instance->api_password(),
            'existingSecret' => $use_secrets ? $secrets->ref('wordpress-password')['name'] : '',
            'wordpressPlugins' => $app_instance->configuration('wordpress-plugins'),
            'wordpressUsername' => $app_instance->configuration('wordpress-username'),
            'wordpressScheme' => $app_instance->configuration('ingress-tls') ? 'https' : 'http',
        ];

        // Symfony's Yaml::dump() renders an empty PHP array as `{}`, which the
        // chart's schema rejects for the list-typed sidecars. Omit it when empty
        // so the chart's own `[]` default applies.
        if (! $values['sidecars']) {
            unset($values['sidecars']);
        }

        return $values;
    }
}
