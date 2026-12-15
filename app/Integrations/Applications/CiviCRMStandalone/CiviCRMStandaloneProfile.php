<?php

namespace App\Integrations\Applications\CiviCRMStandalone;

use App\AppInstance;
use App\Integrations\Applications\AppProfile;
use App\Support\Facades\Application;

class CiviCRMStandaloneProfile extends AppProfile
{
    protected $name = 'civicrm-standalone';

    protected $activation_type = 'chart';

    protected $compatibility = ['helm_chart', 'rancher'];

    protected $helm_chart = CiviCRMStandaloneChart::class;

    /**
     * The chart creates the admin with `civicrm-username`, so that is the local admin.
     */
    public function adminUsername(AppInstance $app_instance): string
    {
        return Application::instance($app_instance)->configuration('civicrm-username') ?: 'admin';
    }

    protected $recommendations = [
        'image_repo' => 'civicrm/civicrm',
        'image_version' => '6.21.2',
        'image_registry' => 'docker.io',
        // The HelmForge generic chart, as for GenericAppProfile (see CiviCRMStandaloneChart)
        'helm_chart_repo' => 'https://repo.helmforge.dev',
        'helm_chart_name' => 'generic',
        'helm_chart_version' => '3.2.4',
    ];

    protected $role_groups = [
        'civicrm' => [
            'id' => 'civicrm',
            'label' => 'CiviCRM',
            'roles' => [
                'admin',
                'staff',
            ],
        ],
    ];

    protected $roles = [
        'admin' => [
            'id' => 'admin',
            'label' => 'Admininstrator',
            'role_group' => 'civicrm',
            'access_type' => 'standard',
        ],
        'staff' => [
            'id' => 'staff',
            'label' => 'User',
            'role_group' => 'civicrm',
            'access_type' => 'standard',
        ],
    ];

    /**
     * The volume that holds the files, the site's settings among them: on until the plan says otherwise,
     * as a site that loses them on a restart is not installed any more.
     */
    protected $volumes = [
        'data' => ['label' => 'admin.volumes.data', 'size' => 'quota', 'claim' => true, 'enabled' => true, 'storage_class' => '', 'access_mode' => 'ReadWriteOnce'],
    ];

    protected $configurations = [
        'replicaCount' => [
            'name' => 'replicaCount',
            'type' => 'int',
            'persistent' => true,
            'default' => 1,
            'validations' => 'integer|required',
        ],
        'resources-requests-cpu' => [
            'name' => 'resources-requests-cpu',
            'type' => 'string',
            'default' => '500m',
            'persistent' => false,
            'validations' => '',
        ],
        'resources-requests-memory' => [
            'name' => 'resources-requests-memory',
            'type' => 'string',
            'default' => '500Mi',
            'persistent' => false,
            'validations' => '',
        ],
        'resources-limits-cpu' => [
            'name' => 'resources-limits-cpu',
            'type' => 'string',
            'default' => '1250m',
            'persistent' => false,
            'validations' => '',
        ],
        'resources-limits-memory' => [
            'name' => 'resources-limits-memory',
            'type' => 'string',
            'default' => '1Gi',
            'persistent' => false,
            'validations' => '',
        ],
        'image-pullPolicy' => [
            'name' => 'image-pullPolicy',
            'type' => 'string',
            'default' => 'IfNotPresent',
            'persistent' => false,
            'validations' => 'in:IfNotPresent,Always,Never',
        ],
        'civicrm-username' => [
            'name' => 'civicrm-username',
            'type' => 'string',
            'default' => 'admin',
            'persistent' => true,
            'validations' => 'nullable|string',
        ],
        // The image doesn't install CiviCRM itself. On, a pod runs the image's installer first (once:
        // it leaves a site that is installed alone), with the admin below. Off, CiviCRM is installed
        // in the browser, or by whoever restores a site onto the volume.
        'install-enabled' => [
            'name' => 'install-enabled',
            'type' => 'bool',
            'default' => false,
            'persistent' => false,
            'validations' => 'boolean',
        ],
        'ingress-enabled' => [
            'name' => 'ingress-enabled',
            'type' => 'bool',
            'default' => false,
            'persistent' => false,
            'validations' => 'boolean',
        ],
        'ingress-tls' => [
            'name' => 'ingress-tls',
            'type' => 'bool',
            'default' => false,
            'persistent' => false,
            'validations' => 'boolean',
        ],
        'ingress-className' => [
            'name' => 'ingress-className',
            'type' => 'string',
            'default' => 'traefik',
            'persistent' => false,
            'validations' => 'nullable|string',
        ],
        'ingress-annotations' => [
            'name' => 'ingress-annotations',
            'type' => 'yaml',
            // A flat map of text: the admin's page shows it as rows
            'editor' => 'key_value',
            'persistent' => false,
            'validations' => 'array',
            'default' => [
                'cert-manager.io/cluster-issuer' => 'letsencrypt-production',
                'traefik.ingress.kubernetes.io/router.middlewares' => 'https-redirect@kubernetescrd',
            ],
        ],
        'civicrm-php-memory-limit' => [
            'name' => 'civicrm-php-memory-limit',
            'type' => 'string',
            'default' => '512M',
            'persistent' => false,
            'validations' => 'required|string',
        ],
    ];
}
