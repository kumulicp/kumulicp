<?php

use App\Support\InstanceSettings\ChartSettingsCatalog;

function catalog_settings(array $values, ?array $schema = null): array
{
    $settings = [];

    foreach ((new ChartSettingsCatalog)->settings($values, $schema) as $setting) {
        $settings[$setting['name']] = $setting;
    }

    return $settings;
}

it('lists the leaves of the default values under the name that gives their path back', function () {
    $settings = catalog_settings([
        'replicaCount' => 1,
        'ingress' => ['enabled' => false, 'tls' => ['enabled' => true, 'secretName' => '']],
    ]);

    expect(array_keys($settings))->toBe(['ingress-enabled', 'ingress-tls-enabled', 'ingress-tls-secretName', 'replicaCount'])
        ->and($settings['ingress-tls-enabled'])->toMatchArray(['path' => 'ingress.tls.enabled', 'type' => 'bool', 'default' => true])
        ->and($settings['replicaCount'])->toMatchArray(['path' => 'replicaCount', 'type' => 'int', 'default' => 1])
        ->and($settings['ingress-tls-secretName']['type'])->toBe('string');

    foreach ($settings as $setting) {
        expect(str_replace('-', '.', $setting['name']))->toBe($setting['path']);
    }
});

it('takes the description, type and allowed values from the schema', function () {
    $settings = catalog_settings(
        ['image' => ['pullPolicy' => 'IfNotPresent'], 'timeout' => 30, 'ratio' => 0.5],
        ['properties' => [
            'image' => ['properties' => ['pullPolicy' => [
                'enum' => ['Always', 'IfNotPresent', 'Never'],
                'description' => 'When the image is pulled',
            ]]],
            'timeout' => ['type' => 'integer', 'title' => 'Seconds before giving up'],
            'ratio' => ['type' => 'number'],
        ]],
    );

    expect($settings['image-pullPolicy'])->toMatchArray([
        'type' => 'enum',
        'options' => ['Always', 'IfNotPresent', 'Never'],
        'description' => 'When the image is pulled',
        'default' => 'IfNotPresent',
    ])
        ->and($settings['timeout'])->toMatchArray(['type' => 'int', 'description' => 'Seconds before giving up'])
        // A number with a fraction can't be an int
        ->and($settings['ratio']['type'])->toBe('string')
        ->and($settings['ratio']['description'])->toBeNull();
});

it('lists a setting that only the schema has, with the schema default', function () {
    $settings = catalog_settings([], ['properties' => [
        'metrics' => ['properties' => ['enabled' => ['type' => 'boolean', 'default' => true, 'description' => 'Expose metrics']]],
    ]]);

    expect($settings)->toHaveKey('metrics-enabled')
        ->and($settings['metrics-enabled'])->toMatchArray(['type' => 'bool', 'default' => true, 'description' => 'Expose metrics']);
});

it('leaves out what a single value could not be given for', function () {
    $settings = catalog_settings([
        'hosts' => ['a.example.com'],
        'annotations' => [],
        'podLabels' => (object) [],
        'extra-env' => 'x',
        '9lives' => 'x',
        'with space' => 'x',
        'ingress' => ['annotations' => ['nginx.ingress/rewrite' => 'on'], 'class' => 'nginx'],
        'kept' => 'yes',
    ], ['properties' => ['tolerations' => ['type' => 'array'], 'affinity' => ['type' => 'object']]]);

    expect(array_keys($settings))->toBe(['ingress-class', 'kept']);
});

it('reads the first named type when a schema allows several', function () {
    $settings = catalog_settings(['port' => null, 'name' => null], ['properties' => [
        'port' => ['type' => ['null', 'integer']],
        'name' => ['type' => ['string', 'null']],
    ]]);

    expect($settings['port']['type'])->toBe('int')
        ->and($settings['name']['type'])->toBe('string');
});

it('gives a multi-line default a textarea', function () {
    expect(catalog_settings(['config' => "a: 1\nb: 2"])['config']['type'])->toBe('textarea');
});

it('ignores an enum it could not offer as choices', function () {
    $settings = catalog_settings(['mode' => 'a', 'level' => 'b', 'workers' => 2], ['properties' => [
        'mode' => ['enum' => []],
        'level' => ['enum' => [['nested']]],
        'workers' => ['type' => 'integer', 'enum' => [1, 2, 4]],
    ]]);

    expect($settings['mode']['type'])->toBe('string')
        ->and($settings['mode']['options'])->toBeNull()
        ->and($settings['level']['options'])->toBeNull()
        // A choice is kept as text, so a number the chart limits to stays a number
        ->and($settings['workers'])->toMatchArray(['type' => 'int', 'options' => null]);
});

it('stops going down at a depth that a recursive schema could not run past', function () {
    $values = ['value' => 'x'];

    for ($level = 0; $level < 20; $level++) {
        $values = ['level' => $values];
    }

    expect(catalog_settings($values))->toBe([]);
});
