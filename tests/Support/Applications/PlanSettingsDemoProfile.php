<?php

namespace Tests\Support\Applications;

/**
 * An app with one configuration of each type the plan's page edits, so that what the page and the bulk editor store
 * for each can be pinned (docs/app-plan-settings-plan.md, Slice 0).
 */
class PlanSettingsDemoProfile extends DemoAppProfile
{
    protected $name = 'plan_settings_demo';

    protected $configurations = [
        'text' => [
            'name' => 'text',
            'type' => 'string',
            'persistent' => false,
            'default' => 'default-text',
            'validations' => 'nullable|string',
        ],
        'count' => [
            'name' => 'count',
            'type' => 'int',
            'persistent' => false,
            'default' => 3,
            'validations' => 'nullable|integer',
        ],
        'flag' => [
            'name' => 'flag',
            'type' => 'bool',
            'persistent' => false,
            'default' => false,
            'validations' => 'boolean',
        ],
        'secret' => [
            'name' => 'secret',
            'type' => 'password',
            'persistent' => false,
            'default' => '',
            'validations' => 'nullable|string',
        ],
        'blob' => [
            'name' => 'blob',
            'type' => 'json',
            'persistent' => true,
            'default' => ['a' => 1],
            'validations' => 'json',
        ],
        'map' => [
            'name' => 'map',
            'type' => 'yaml',
            'editor' => 'key_value',
            'persistent' => true,
            'default' => [],
            'validations' => 'nullable|array',
        ],
        'kind' => [
            'name' => 'kind',
            'type' => 'enum',
            'persistent' => false,
            'default' => 'a',
            'options' => [['text' => 'A', 'value' => 'a'], ['text' => 'B', 'value' => 'b']],
            'validations' => 'nullable|string',
        ],
    ];
}
