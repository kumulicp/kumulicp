<?php

use App\Actions\Apps\ApplicationVolumeResize;
use App\Actions\Apps\VolumeResize\GrowClaim;
use App\Actions\Apps\VolumeResize\StartApp;
use App\Actions\Apps\VolumeResize\StopApp;
use App\AppInstance;
use App\Console\Calls\CheckVolumeUsage;
use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Support\Facades\Action;
use App\Support\Volumes\Volumes;
use App\Support\Volumes\VolumesForm;
use App\Task;
use App\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\NodeStats;
use Tests\Support\Applications\VolumeFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * A volume the cluster would not grow while its app runs can be made bigger with the app stopped
 * (docs/volume-sizing-plan.md): the admin asks for it, the app is stopped, the claim is asked for the size and
 * waited on, and the app is started again.
 */
beforeEach(function () {
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();
    (new TestSupports)->seed();
    $this->actingAs(User::find(1));
});

// A Nextcloud whose plan allows 60 Gi, with its 40 Gi claim holding 38, which the cluster would not grow (it would be
// given 50: what is held and twice the room it keeps, to the step)
function refusedApp(bool $refuse = true): AppInstance
{
    [$app_instance, $server] = NodeStats::app(
        ['nc-data'],
        [['claim' => 'nc-data', 'usedBytes' => NodeStats::gi(38), 'capacityBytes' => NodeStats::gi(40)]],
        [],
        ['nc-data' => '40Gi'],
        $refuse,
    );

    $plan = $app_instance->plan;
    $plan->forceFill(['settings' => array_replace_recursive($plan->settings, ['base' => ['storage' => 60]])])->save();

    (new CheckVolumeUsage)->server($server);

    return $app_instance->fresh();
}

function resizeUrl(AppInstance $app_instance): string
{
    return "/admin/organizations/{$app_instance->organization_id}/apps/{$app_instance->id}/volumes/data/resize-offline";
}

function resizeTask(AppInstance $app_instance, int $size = 60): Task
{
    return Action::execute(new ApplicationVolumeResize($app_instance, 'data', $size))->fresh();
}

it('offers to resize offline a volume the cluster would not grow, with the size it would have been given', function () {
    $app_instance = refusedApp();

    $field = collect(VolumesForm::fields($app_instance, Volumes::for($app_instance)))->firstWhere('name', 'data');

    expect($app_instance->setting('volumes.data.growth_problem'))->toBe('refused')
        ->and($field['resize_offline'])->toBe(50);
});

it('does not offer it for a volume that was grown, or has room', function () {
    $app_instance = refusedApp(refuse: false);

    $field = collect(VolumesForm::fields($app_instance, Volumes::for($app_instance)))->firstWhere('name', 'data');

    expect($field['resize_offline'])->toBeNull();
});

it('does not offer it while the app is not active', function () {
    $app_instance = refusedApp();
    $app_instance->forceFill(['status' => 'updating'])->save();

    $field = collect(VolumesForm::fields($app_instance->fresh(), Volumes::for($app_instance->fresh())))->firstWhere('name', 'data');

    expect($field['resize_offline'])->toBeNull();
});

it('starts the resize when the admin asks, and stops the app from being offered it again', function () {
    $app_instance = refusedApp();

    $this->post(resizeUrl($app_instance))->assertSessionHas('success');

    $task = Task::where('action_slug', 'application_volume_resize')->where('app_instance_id', $app_instance->id)->first();

    expect($task)->not->toBeNull()
        ->and($task->getValue('volume'))->toBe('data')
        ->and($task->getValue('size'))->toBe(50)
        ->and($app_instance->fresh()->status)->toBe('updating');

    $field = collect(VolumesForm::fields($app_instance->fresh(), Volumes::for($app_instance->fresh())))->firstWhere('name', 'data');
    expect($field['resize_offline'])->toBeNull();
});

it('does not start it for a volume that is not offered it', function () {
    $app_instance = refusedApp(refuse: false);

    $this->post(resizeUrl($app_instance))->assertSessionHas('error');

    expect(Task::where('action_slug', 'application_volume_resize')->exists())->toBeFalse();
});

it('has the chart of an app that is being resized scale its release to zero', function () {
    $app_instance = Fixtures::instance('nextcloud', settings: [ApplicationVolumeResize::STOP_SETTING => true]);

    expect(Fixtures::chart($app_instance->fresh())->replicaCount())->toBe(0);
});

it('asks for the claim to be the size and waits for the cluster to have made it so', function () {
    $app_instance = refusedApp(refuse: false);
    $task = resizeTask($app_instance);

    // The cluster still has the claim at the size it had
    $result = (new GrowClaim)->run($task);

    expect($result->outcome)->toBe('wait')
        ->and($app_instance->fresh()->setting('volumes.data.size'))->toBe(60);

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && str_contains($request->url(), 'nc-data') && ($request['spec']['resources']['requests']['storage'] ?? null) === '60Gi');

    expect((new GrowClaim)->check($task)->outcome)->toBe('wait');
});

it('is done when the claim has the size', function () {
    $app_instance = refusedApp(refuse: false);

    expect((new GrowClaim)->check(resizeTask($app_instance, 40))->outcome)->toBe('done');
});

it('knows a claim that is grown and only has its filesystem left', function () {
    $claim = fn (array $status) => ['spec' => ['resources' => ['requests' => ['storage' => '60Gi']]], 'status' => $status];

    $pending = $claim(['capacity' => ['storage' => '40Gi'], 'conditions' => [['type' => 'FileSystemResizePending', 'status' => 'True']]]);
    $waiting = $claim(['capacity' => ['storage' => '40Gi'], 'conditions' => [['type' => 'Resizing', 'status' => 'True']]]);

    expect(ClaimGrowth::awaitsFilesystem($pending))->toBeTrue()
        ->and(ClaimGrowth::awaitsFilesystem($waiting))->toBeFalse()
        ->and(ClaimGrowth::capacity($pending))->toBe(40)
        ->and(ClaimGrowth::capacity($claim([])))->toBe(0);
});

it('fails, and keeps the size it had, when the cluster would not make the claim bigger', function () {
    $app_instance = refusedApp();
    $task = resizeTask($app_instance);

    $result = (new GrowClaim)->run($task);

    expect($result->outcome)->toBe('fail')
        ->and($app_instance->fresh()->setting('volumes.data.size'))->not->toBe(60);
});

it('stops the app for the resize, and starts it again whichever step fails', function () {
    $app_instance = refusedApp(refuse: false);
    $task = resizeTask($app_instance);

    (new StopApp)->run($task);

    expect($app_instance->fresh()->setting(ApplicationVolumeResize::STOP_SETTING))->toBeTrue();

    (new StopApp)->rollback($task);

    expect($app_instance->fresh()->setting(ApplicationVolumeResize::STOP_SETTING))->toBeFalse()
        ->and($app_instance->fresh()->status)->toBe('active');
});

it('starts the app again once the claim is the size', function () {
    $app_instance = refusedApp(refuse: false);
    $task = resizeTask($app_instance);
    (new StopApp)->run($task);

    (new StartApp)->run($task);

    expect($app_instance->fresh()->setting(ApplicationVolumeResize::STOP_SETTING))->toBeFalse();
});

it('starts over with what it was asked, and the app updating again', function () {
    $app_instance = refusedApp(refuse: false);
    $task = resizeTask($app_instance);
    $task->custom_values = [...$task->customValues(), 'stop_update_task_id' => 99];
    $task->save();
    $app_instance->forceFill(['status' => 'active'])->save();

    ApplicationVolumeResize::reset($task);

    expect($task->customValues())->toBe(['volume' => 'data', 'size' => 60])
        ->and($app_instance->fresh()->status)->toBe('updating');
});
