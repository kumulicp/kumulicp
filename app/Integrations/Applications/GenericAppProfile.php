<?php

namespace App\Integrations\Applications;

use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\Charts\GenericChart;
use App\Support\Facades\Application;

class GenericAppProfile extends AppProfile
{
    protected $name = 'generic';

    protected $activation_type = 'chart';

    protected $compatibility = ['openid', 'ldap', 'shareable', 'helm_chart'];

    protected $helm_chart = GenericChart::class;

    // The "generic" chart from https://github.com/helmforgedev/charts --
    // published both as a classic Helm repo and as an OCI registry. See
    // GenericChart for which subset of its schema this profile drives.
    protected $recommendations = [
        'helm_chart_repo' => 'https://repo.helmforge.dev',
        'helm_chart_name' => 'generic',
        'helm_chart_version' => '3.1.5',
    ];

    protected $configurations = [
        'image-pullPolicy' => [
            'name' => 'image-pullPolicy',
            'type' => 'string',
            'persistent' => false,
            'default' => 'IfNotPresent',
            'validations' => 'in:IfNotPresent,Always,Never',
        ],
        'replicaCount' => [
            'name' => 'replicaCount',
            'type' => 'int',
            'persistent' => false,
            'default' => 1,
            'validations' => 'integer|required',
        ],
        // Plain (non-secret) env vars. Secrets go on the plan's Secrets tab.
        'env' => [
            'name' => 'env',
            'type' => 'yaml',
            'persistent' => true,
            'default' => [],
            'validations' => 'nullable|array',
        ],
        'resources-requests-cpu' => [
            'name' => 'resources-requests-cpu',
            'type' => 'string',
            'default' => '250m',
            'persistent' => false,
            'validations' => 'required|string',
        ],
        'resources-requests-memory' => [
            'name' => 'resources-requests-memory',
            'type' => 'string',
            'default' => '256Mi',
            'persistent' => false,
            'validations' => 'required|string',
        ],
        'resources-limits-cpu' => [
            'name' => 'resources-limits-cpu',
            'type' => 'string',
            'default' => '1000m',
            'persistent' => false,
            'validations' => 'required|string',
        ],
        'resources-limits-memory' => [
            'name' => 'resources-limits-memory',
            'type' => 'string',
            'default' => '512Mi',
            'persistent' => false,
            'validations' => 'required|string',
        ],
        'persistence-enabled' => [
            'name' => 'persistence-enabled',
            'type' => 'bool',
            'persistent' => true,
            'default' => false,
            'validations' => 'boolean',
        ],
        // One PVC per `persistence-<index>-*` group; see
        // resources/js/services/arrayConfigs.ts for how these are grouped and
        // cloned on the plan configurations page. `name` and `mountPath` must
        // be unique across items, so edit them on any item you add.
        'persistence-0-name' => [
            'name' => 'persistence-0-name',
            'type' => 'string',
            'persistent' => true,
            'default' => 'data',
            'validations' => 'nullable|string',
        ],
        'persistence-0-mountPath' => [
            'name' => 'persistence-0-mountPath',
            'type' => 'string',
            'persistent' => true,
            'default' => '/data',
            'validations' => 'nullable|string',
        ],
        // HTTP path (e.g. /health) for the readiness and startup probes on the
        // app port. Empty disables probing.
        'probe-path' => [
            'name' => 'probe-path',
            'type' => 'string',
            'persistent' => false,
            'default' => '',
            'validations' => 'nullable|string|starts_with:/',
        ],
        // Empty (or 0) leaves the user/group to the image. fsGroup makes
        // mounted volumes writable by non-root images.
        'security-runAsUser' => [
            'name' => 'security-runAsUser',
            'type' => 'int',
            'persistent' => false,
            'default' => null,
            'validations' => 'nullable|integer|min:0',
        ],
        'security-fsGroup' => [
            'name' => 'security-fsGroup',
            'type' => 'int',
            'persistent' => false,
            'default' => null,
            'validations' => 'nullable|integer|min:0',
        ],
        'ingress-enabled' => [
            'name' => 'ingress-enabled',
            'type' => 'bool',
            'persistent' => false,
            'default' => false,
            'validations' => 'boolean',
        ],
        'ingress-tls' => [
            'name' => 'ingress-tls',
            'type' => 'bool',
            'persistent' => false,
            'default' => false,
            'validations' => 'boolean',
        ],
        'ingress-className' => [
            'name' => 'ingress-className',
            'type' => 'string',
            'persistent' => false,
            'default' => 'traefik',
            'validations' => 'nullable|string',
        ],
        'ingress-annotations' => [
            'name' => 'ingress-annotations',
            'type' => 'yaml',
            'persistent' => false,
            'default' => [],
            'validations' => 'nullable|array',
        ],
    ];

    /**
     * None of its own: the volumes are a list the plan defines (`persistence-<index>-name` and `mountPath`),
     * so they are made for the instance (volumesFor()).
     */
    public function volumes(): array
    {
        return [];
    }

    /**
     * One volume for each item of the plan's list, by the item's name. Each takes a claim, and follows the
     * quota unless the plan gives it a size of its own. The class, the access mode and the size are the
     * volume's, at `volumes.<name>`, like every app's.
     */
    public function volumesFor(AppInstance $app_instance): array
    {
        $volumes = [];

        foreach (Application::instance($app_instance)->arrayConfiguration('persistence') as $item) {
            $name = $item['name'] ?? null;

            // The chart says so when the name is not one
            if (! is_string($name) || ! preg_match('/^[a-z0-9]([-a-z0-9]*[a-z0-9])?$/', $name)) {
                continue;
            }

            $fixed = $app_instance->plan?->setting("volumes.{$name}.size");

            $volumes[$name] = [
                'label' => $name,
                'size' => is_numeric($fixed) && (int) $fixed >= 1 ? (int) $fixed : 'quota',
                'claim' => true,
                'enabled' => true,
                'storage_class' => '',
                'access_mode' => 'ReadWriteOnce',
            ];
        }

        return $volumes;
    }
}
