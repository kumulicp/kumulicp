<?php

namespace Tests\Support\Applications;

/**
 * An app of the kind a plugin module brings: registered from outside the core (see AppProfileRegistry), and
 * declaring the flags core reads from a configuration: `persistent`, and `personalized` (the customer may change
 * it, as the ERPNext plugin does for its timezone and currency). One configuration for each combination, so that
 * what `AppInstanceService::configuration()` does with each can be pinned
 * (docs/instance-settings-plan.md, Slice 0).
 */
class PrecedenceDemoProfile extends DemoAppProfile
{
    protected $name = 'precedence_demo';

    // Keys of its own that it writes to an instance's settings, as the ERPNext plugin writes its API token's
    protected $instance_settings = [
        'plugin_state' => ['owner' => 'system'],
        'plugin_choice' => ['owner' => 'admin', 'aspect' => 'settings'],
    ];

    protected $configurations = [
        // Neither flag: the admin's override, else the plan's, else the default
        'plain' => [
            'name' => 'plain',
            'type' => 'string',
            'persistent' => false,
            'default' => 'default-plain',
            'validations' => 'nullable|string',
        ],
        // Fixed when the app is activated: what the instance holds, else the plan's, else the default
        'fixed' => [
            'name' => 'fixed',
            'type' => 'string',
            'persistent' => true,
            'default' => 'default-fixed',
            'validations' => 'nullable|string',
        ],
        // The customer may change it: the admin's override, else the customer's, else the plan's
        'custom' => [
            'name' => 'custom',
            'type' => 'string',
            'persistent' => false,
            'personalized' => true,
            'default' => 'default-custom',
            'validations' => 'nullable|string',
        ],
        'fixed-custom' => [
            'name' => 'fixed-custom',
            'type' => 'string',
            'persistent' => true,
            'personalized' => true,
            'default' => 'default-fixed-custom',
            'validations' => 'nullable|string',
        ],
        // The customer's, of the other types the page has
        'custom-number' => [
            'name' => 'custom-number',
            'type' => 'int',
            'persistent' => false,
            'personalized' => true,
            'default' => 5,
            'validations' => 'nullable|integer',
        ],
        'custom-flag' => [
            'name' => 'custom-flag',
            'type' => 'bool',
            'persistent' => false,
            'personalized' => true,
            'default' => false,
            'validations' => 'boolean',
        ],
        'custom-secret' => [
            'name' => 'custom-secret',
            'type' => 'password',
            'persistent' => false,
            'personalized' => true,
            'default' => '',
            'validations' => 'nullable|string',
        ],
    ];
}
