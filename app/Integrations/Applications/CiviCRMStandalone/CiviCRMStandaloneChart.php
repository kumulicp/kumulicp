<?php

namespace App\Integrations\Applications\CiviCRMStandalone;

use App\Integrations\ServerManagers\Kubernetes\Charts\HelmChart;
use App\Support\Facades\Application;
use App\Support\Volumes\Volumes;
use Illuminate\Support\Arr;

// Values builder for CiviCRM Standalone on the HelmForge "generic" chart
// (https://github.com/helmforgedev/charts/tree/main/charts/generic), running the
// official image (https://hub.docker.com/r/civicrm/civicrm, documented at
// https://github.com/civicrm/civicrm-docker). The image is configured by environment
// variables, takes the organization's database server as its database, and keeps its
// state in /var/www/html/{public,private,ext}, which share the app's one volume.
class CiviCRMStandaloneChart extends HelmChart
{
    public $chart_name = 'civicrm-standalone';

    // Where the image keeps what has to survive a restart, as sub paths of the volume
    private const PATHS = [
        'public' => '/var/www/html/public',
        'private' => '/var/www/html/private',
        'ext' => '/var/www/html/ext',
    ];

    // `cv core:install` writes the site's settings here, so it is there once CiviCRM is installed
    private const SETTINGS_FILE = '/var/www/html/private/civicrm.settings.php';

    private const PORT = 80;

    // The user Apache runs the site as, and so the one that owns its files
    private const WEB_USER = 33;

    public function values(): array
    {
        $app_instance = Application::instance($this->app_instance);
        $version = $this->app_instance->version;
        $fullname = $app_instance->setOverrideIfEmpty('chart.values.fullNameOverride', $this->organization->slug.'-'.$this->chartName());
        $database_server = $app_instance->server('database')?->server;

        $values = [
            'fullnameOverride' => $fullname,
            'replicaCount' => $this->replicaCount(),
            'image' => [
                'repository' => $this->imageRegistry().'/'.$version->setting('image_repo_name'),
                'tag' => $version->name,
                'pullPolicy' => $app_instance->configuration('image-pullPolicy'),
            ],
            'imagePullSecrets' => array_map(fn ($name) => ['name' => $name], $this->imagePullSecrets()),
            'containers' => [
                [
                    'name' => 'app',
                    'ports' => [['containerPort' => self::PORT]],
                    // The image's own check: the login page is served once Apache and PHP are up. On the
                    // container, not the chart's global probes: those are given to an init container too,
                    // which Kubernetes doesn't allow to have them.
                    'readinessProbe' => ['httpGet' => ['path' => '/civicrm/login', 'port' => self::PORT], 'periodSeconds' => 10],
                    'startupProbe' => ['httpGet' => ['path' => '/civicrm/login', 'port' => self::PORT], 'periodSeconds' => 5, 'failureThreshold' => 60],
                ],
            ],
            // Every container gets these, the installer's too
            'env' => array_merge($this->databaseEnv($app_instance, $database_server), [
                ['name' => 'CIVICRM_UF_BASEURL', 'value' => $app_instance->address()],
                ['name' => 'PHP_MEMORY_LIMIT', 'value' => (string) $app_instance->configuration('civicrm-php-memory-limit')],
            ], $this->extraEnv()),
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
            'service' => [
                'enabled' => true,
                'port' => self::PORT,
                'targetPort' => self::PORT,
            ],
            'ingress' => [
                'enabled' => $this->appEnabled() && ! $this->inMaintenance() && $app_instance->configuration('ingress-enabled'), // If app is disabled, also disable ingress so it's not accessible from internet without deleting app and losing data. In maintenance mode the maintenance release serves the domain instead
                'ingressClassName' => $app_instance->configuration('ingress-className'),
                // Platform-managed annotations win over admin-supplied ones
                'annotations' => array_merge((array) $app_instance->configuration('ingress-annotations'), $app_instance->configuration('ingress-tls') ? [
                    'cert-manager.io/cluster-issuer' => $this->clusterIssuer(),
                ] : []),
                'hosts' => [
                    ['host' => $this->app_instance->domain(), 'paths' => [['path' => '/', 'pathType' => 'Prefix']]],
                ],
                'tls' => $app_instance->configuration('ingress-tls') ? [
                    [
                        'hosts' => [$this->app_instance->domain()],
                        'secretName' => $fullname.'-tls',
                    ],
                ] : [],
            ],
            // Apache starts as root, to bind its port and then drop to www-data, so the
            // chart's default of dropping every capability can't be kept. It gets back
            // the ones that needs and nothing more.
            'securityContext' => [
                'capabilities' => [
                    'drop' => ['ALL'],
                    'add' => ['CHOWN', 'DAC_OVERRIDE', 'NET_BIND_SERVICE', 'SETGID', 'SETUID'],
                ],
            ],
            // Makes the volume writable by www-data
            'podSecurityContext' => ['fsGroup' => self::WEB_USER],
        ];

        if ($installer = $this->installer($app_instance)) {
            $values['initContainers'] = [$installer];
        }

        if ($persistence = $this->persistence($fullname)) {
            $values['persistence'] = $persistence;

            // A rolling update starts the new pod before stopping the old one, so two pods would share the same
            // volume (a ReadWriteOnce claim can get stuck attaching). `null` removes the chart's default
            // rollingUpdate block, which can't be combined with Recreate.
            $values['updateStrategy'] = ['type' => 'Recreate', 'rollingUpdate' => null];
        }

        // The secrets are in `env` as secretKeyRefs, in a Secret kumulicp manages outside the chart, which
        // can't see it change: carry its checksum so the pods restart when it does.
        if (! $this->secrets()->isEmpty()) {
            $values['podAnnotations'] = ['kumulicp.io/secrets-checksum' => $this->secrets()->checksum()];
        }

        // Symfony's Yaml::dump() renders an empty PHP array as `{}`, which the chart's schema rejects
        // for these list-typed values. Omit them when empty so the chart's own `[]` defaults apply.
        foreach (['imagePullSecrets', 'ingress.tls'] as $list) {
            if (! Arr::get($values, $list)) {
                Arr::forget($values, $list);
            }
        }

        return $values;
    }

    /**
     * What the image reads to connect to its database (CIVICRM_DB_*).
     *
     * @return array<int, array<string, mixed>>
     */
    private function databaseEnv($app_instance, $database_server): array
    {
        return [
            ['name' => 'CIVICRM_DB_HOST', 'value' => $database_server ? $database_server->internal_address : ''],
            ['name' => 'CIVICRM_DB_PORT', 'value' => '3306'],
            ['name' => 'CIVICRM_DB_NAME', 'value' => $app_instance->databasename],
            ['name' => 'CIVICRM_DB_USER', 'value' => $app_instance->databasename],
            $this->secretEnv('CIVICRM_DB_PASSWORD', $this->app_instance->dbPassword()),
        ];
    }

    /**
     * The one-off install of CiviCRM into the database, if the plan has it on. The image doesn't
     * install itself: this is its own `civicrm-docker-install`, run as the user Apache runs as, in a
     * container that has the volume and the database settings the pod has. It leaves CiviCRM
     * alone once it is installed, as the install would fail on a site that has been.
     *
     * @return array<string, mixed>|null
     */
    private function installer($app_instance): ?array
    {
        if (! $app_instance->configuration('install-enabled')) {
            return null;
        }

        return [
            'name' => 'install',
            'command' => ['sh', '-c', 'if [ -f '.self::SETTINGS_FILE.' ]; then echo "CiviCRM is already installed"; else exec civicrm-docker-install; fi'],
            'env' => [
                ['name' => 'CIVICRM_ADMIN_USER', 'value' => (string) $app_instance->configuration('civicrm-username')],
                $this->secretEnv('CIVICRM_ADMIN_PASS', $app_instance->api_password()),
            ],
            'securityContext' => ['runAsUser' => self::WEB_USER, 'runAsGroup' => self::WEB_USER],
        ];
    }

    /**
     * The volume the app keeps its files on, claimed by the chart (or the claim it is told to use),
     * with each of the image's directories on a path of its own on it.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function persistence(string $fullname): array
    {
        $data = Volumes::for($this->app_instance, $this->app_storage)->get('data');

        if (! $data->enabled()) {
            return [];
        }

        $existing_claim = $data->claim();

        $claims = $existing_claim ? [] : [array_filter([
            'name' => 'data',
            'storage' => $data->grow().'Gi',
            'accessModes' => array_filter([$data->accessMode() ?? 'ReadWriteOnce']),
            'storageClassName' => $data->storageClass() ?: null,
        ])];

        return array_filter([
            'persistentVolumeClaims' => $claims,
            'volumes' => [[
                'name' => 'data',
                'persistentVolumeClaim' => ['claimName' => $existing_claim ?: "{$fullname}-data"],
            ]],
            'mounts' => array_map(
                fn (string $sub_path, string $mount_path) => ['name' => 'data', 'mountPath' => $mount_path, 'subPath' => $sub_path],
                array_keys(self::PATHS),
                array_values(self::PATHS),
            ),
        ]);
    }
}
