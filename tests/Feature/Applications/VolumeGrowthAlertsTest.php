<?php

use App\AdditionalStorage;
use App\AppInstance;
use App\Console\Calls\CheckVolumeUsage;
use App\Notifications\VolumeGrowthStuck;
use App\Support\Volumes\ServerVolumes;
use App\Support\Volumes\Volumes;
use App\Support\Volumes\VolumesForm;
use App\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\NodeStats;
use Tests\Support\Applications\VolumeFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * A volume that is low on space and could not be grown says so on its card, on the server's page, and to the admins:
 * it is as big as the subscription allows, or the cluster would not grow its claim.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
});

// A Nextcloud whose plan allows $allowed Gi (nothing more), with its claim at that size holding $used Gi
function stuckApp(int $allowed, float $used, bool $refuse = false, ?string $requested = null): array
{
    [$app_instance, $server] = NodeStats::app(
        ['nc-data'],
        [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi($used), 'capacityBytes' => NodeStats::gi($allowed)]],
        [],
        ['nc-data' => $requested ?? "{$allowed}Gi"],
        $refuse,
    );

    $plan = $app_instance->plan;
    $plan->forceFill(['settings' => array_replace_recursive($plan->settings, ['base' => ['storage' => $allowed]])])->save();

    return [$app_instance->fresh(), $server];
}

function dataField(AppInstance $app_instance): array
{
    $app_instance = AppInstance::find($app_instance->id);

    return collect(VolumesForm::fields($app_instance, Volumes::for($app_instance)))->firstWhere('name', 'data');
}

it('says a volume that is low on space is as big as the plan allows', function () {
    [$app_instance, $server] = stuckApp(5, 2.4);

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.growth_problem'))->toBe('at_ceiling')
        ->and($app_instance->fresh()->setting('volumes.data.claim_capacity'))->toBe(5)
        ->and(dataField($app_instance)['growth_problem'])->toContain('2.4 of 5 Gi');
});

it('says nothing of a volume that has room', function () {
    [$app_instance, $server] = stuckApp(40, 2);

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.growth_problem'))->toBeNull()
        ->and(dataField($app_instance)['growth_problem'])->toBeNull();
});

it('says so when the cluster would not grow a claim that is low on space', function () {
    [$app_instance, $server] = stuckApp(60, 38, refuse: true, requested: '40Gi');

    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.growth_problem'))->toBe('refused');
});

it('forgets it when the volume has room again', function () {
    [$app_instance, $server] = stuckApp(5, 2.4);
    (new CheckVolumeUsage)->server($server);

    // The subscription grows
    (new AdditionalStorage)->forceFill(['organization_id' => $app_instance->organization_id, 'app_instance_id' => $app_instance->id, 'entity' => 'group', 'name' => 'extra', 'quantity' => 40])->save();
    (new CheckVolumeUsage)->server($server);

    expect($app_instance->fresh()->setting('volumes.data.growth_problem'))->toBeNull();
});

it('words the notice for the admins', function () {
    $app_instance = Fixtures::instance('nextcloud');

    foreach (['at_ceiling', 'refused'] as $reason) {
        $panel = (new VolumeGrowthStuck($app_instance, 'data', $reason))->toPanel();

        expect($panel['title'])->toContain($app_instance->label)
            ->and($panel['message'])->not->toBeEmpty()
            ->and($panel['url'])->toBe("/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/edit");
    }
});

it('lists on the server what needs attention', function () {
    [$app_instance, $server] = stuckApp(5, 2.4);
    (new CheckVolumeUsage)->server($server);

    $summary = ServerVolumes::summary($server->fresh());

    expect($summary['problems'])->toHaveCount(1)
        ->and($summary['problems'][0]['app'])->toBe($app_instance->label)
        ->and($summary['effective'])->toBe('quota');
});

it('lets the server choose how its volumes are sized', function () {
    [$app_instance, $server] = stuckApp(5, 2.4);
    $this->actingAs(User::find(1));
    (new TestSupports)->seed();

    $this->get("/admin/server/servers/{$server->id}/edit")->assertInertia(fn ($page) => $page->where('has_volumes', true));
    expect(ServerVolumes::own($server))->toBeNull();

    $server->forceFill(['settings' => [...$server->settings, 'volume_sizing' => 'usage']])->save();

    expect(ServerVolumes::own($server->fresh()))->toBe('usage')
        ->and(ServerVolumes::summary($server->fresh())['effective'])->toBe('usage');
});

it('lets the admin change how a volume that is in use is sized', function () {
    $this->actingAs(User::find(1));
    (new TestSupports)->seed();
    $app_instance = Fixtures::instance('nextcloud', settings: ['volumes' => ['data' => ['enabled' => true]]]);
    $app_instance->forceFill(['status' => 'active'])->save();
    $url = "/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/volumes/data/sizing";

    $this->put($url, ['sizing' => 'usage'])->assertSessionHasNoErrors();
    expect(Volumes::for($app_instance->fresh())->get('data')->sizing())->toBe('usage');

    $this->put($url, ['sizing' => 'always'])->assertSessionHasErrors('sizing');
    $this->put($url, ['sizing' => null])->assertSessionHasNoErrors();
    expect(Volumes::for($app_instance->fresh())->get('data')->sizing())->toBe('quota');

    $app_instance->forceFill(['status' => 'updating'])->save();
    $this->put($url, ['sizing' => 'usage'])->assertSessionHas('error');
});
