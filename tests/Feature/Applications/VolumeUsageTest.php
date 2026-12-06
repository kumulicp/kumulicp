<?php

use App\Integrations\ServerManagers\Kubernetes\API\VolumeClaims;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeUsage;
use App\Server;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\NodeStats;

/**
 * How full the claims of a cluster are is read from each node's kubelet through the API server
 * (docs/volume-sizing-plan.md, phase 1).
 */
function usageServer(): Server
{
    return Server::factory()->create([
        'interface' => 'kubernetes',
        'address' => 'https://k8s.example.test/',
        'api_key' => 'token',
        'api_secret' => 'secret',
        'settings' => ['k8s_auth_type' => 'bearer_token'],
    ]);
}

it('reads the claims every node reports, and leaves out what is not a measured claim', function () {
    NodeStats::fake(['n1' => NodeStats::summary([
        NodeStats::claim('acme-data', NodeStats::gi(12), NodeStats::gi(40)),
        ['name' => 'config', 'usedBytes' => 4096, 'capacityBytes' => 8192],
        ['name' => 'unmeasured', 'pvcRef' => ['name' => 'local', 'namespace' => 'acme']],
    ])]);

    $claims = VolumeUsage::forServer(usageServer())->collect();

    expect($claims)->toBe(['acme/acme-data' => ['used_bytes' => NodeStats::gi(12), 'capacity_bytes' => NodeStats::gi(40)]]);
});

it('takes the largest of a claim mounted on several nodes', function () {
    NodeStats::fake([
        'n1' => NodeStats::summary([NodeStats::claim('shared', NodeStats::gi(3), NodeStats::gi(40))]),
        'n2' => NodeStats::summary([NodeStats::claim('shared', NodeStats::gi(9), NodeStats::gi(40))]),
    ]);

    expect(VolumeUsage::forServer(usageServer())->collect()['acme/shared']['used_bytes'])->toBe(NodeStats::gi(9));
});

it('goes on with the nodes it can read when one will not answer', function () {
    NodeStats::fake(['n1' => NodeStats::summary([NodeStats::claim('a', NodeStats::gi(1), NodeStats::gi(10))]), 'n2' => null]);

    $usage = VolumeUsage::forServer(usageServer());

    expect($usage->collect())->toHaveKey('acme/a')
        ->and($usage->errors)->toHaveKey('n2');
});

it('says so when the nodes can not be listed', function () {
    Http::fake(fn () => Http::response(['message' => 'forbidden'], 403));

    VolumeUsage::forServer(usageServer())->collect();
})->throws(RuntimeException::class, 'The nodes could not be listed');

it('says how much that is in Gi', function () {
    expect(VolumeUsage::gibibytes(NodeStats::gi(12) + 1024 ** 3 / 2))->toBe(12.5)
        ->and(VolumeUsage::gibibytes(0))->toBe(0.0);
});

it('finds the one claim that fits a volume among the release\'s', function () {
    $volumes = ['data', 'redis-master', 'mariadb'];
    $claims = ['data-nextcloud-0', 'redis-data-nextcloud-redis-master-0', 'data-nextcloud-mariadb-0'];

    expect(VolumeClaims::pick('data', $volumes, $claims))->toBe('data-nextcloud-0')
        ->and(VolumeClaims::pick('mariadb', $volumes, $claims))->toBe('data-nextcloud-mariadb-0')
        ->and(VolumeClaims::pick('redis-master', $volumes, $claims))->toBe('redis-data-nextcloud-redis-master-0');
});

it('does not guess when more than one claim, or none, fits', function () {
    expect(VolumeClaims::pick('data', ['data'], ['one', 'two']))->toBeNull()
        ->and(VolumeClaims::pick('mariadb', ['data', 'mariadb'], ['nextcloud']))->toBeNull()
        ->and(VolumeClaims::pick('data', ['data'], []))->toBeNull();
});
