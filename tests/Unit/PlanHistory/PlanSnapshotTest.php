<?php

use App\Support\PlanHistory\PlanSnapshot;

it('leaves the secrets and the prices out of the settings', function () {
    $settings = PlanSnapshot::settings([
        'secrets' => ['api' => 'encrypted'],
        'base' => ['max' => 1, 'price' => 5, 'price_id' => 'price_base', 'prices' => ['USD' => ['amount' => 5]]],
        'standard' => ['max' => 2, 'price' => 3],
        'features' => ['sso' => ['name' => 'sso', 'status' => 'enabled', 'price' => 1, 'price_id' => 'price_sso', 'settings' => ['a' => 1]]],
        'configurations' => ['price' => 'not a price: it is a setting'],
    ]);

    expect($settings)->toBe([
        'base' => ['max' => 1],
        'standard' => ['max' => 2],
        'features' => ['sso' => ['name' => 'sso', 'status' => 'enabled', 'settings' => ['a' => 1]]],
        'configurations' => ['price' => 'not a price: it is a setting'],
    ]);
});

it('says which settings differ, as dotted paths', function () {
    $before = ['settings' => ['configurations' => ['a' => 1, 'b' => 2, 'gone' => 'x'], 'hosts' => ['one']], 'web_server_id' => 1];
    $after = ['settings' => ['configurations' => ['a' => 1, 'b' => 3, 'new' => 'y'], 'hosts' => ['one', 'two']], 'web_server_id' => 1];

    expect(PlanSnapshot::changed($before, $after))->toBe([
        'settings.configurations.b',
        'settings.configurations.gone',
        'settings.configurations.new',
        // A list is one value
        'settings.hosts',
    ])->and(PlanSnapshot::changed($after, $after))->toBe([]);
});

it('tells a value that was kept as null from one that is gone, and a number from its text', function () {
    expect(PlanSnapshot::changed(['a' => ['b' => null]], ['a' => []]))->toBe(['a', 'a.b'])
        ->and(PlanSnapshot::changed(['a' => ['b' => null]], ['a' => ['b' => null]]))->toBe([])
        ->and(PlanSnapshot::changed(['a' => 1], ['a' => '1']))->toBe(['a']);
});

it('compares what was stored with what is read back', function () {
    $stored = PlanSnapshot::from(['configurations' => ['a' => 1]], '[{"name":"Support"}]', ['web_server_id' => 4]);
    $read = PlanSnapshot::from(['configurations' => ['a' => 1]], [['name' => 'Support']], ['web_server_id' => 4]);

    expect($stored)->toBe($read)
        ->and($stored['features'])->toBe([['name' => 'Support']]);
});
