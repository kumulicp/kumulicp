<?php

use App\AppPlan;
use App\AppVersion;
use App\Support\Facades\Application;
use App\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\Applications\DemoAppProfile;
use Tests\Support\TestSupports;
use Tests\Support\VersionUpdates\ChartArchive;

/**
 * The settings of the chart a plan runs that it can add (docs/plan-config-drafts-plan.md, section 6): found from the
 * plan's active version, read once, and less the names the plan already has.
 */
beforeEach(function () {
    (new TestSupports)->seed();
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();

    Application::register(new DemoAppProfile);
    $this->demoApp = Application::initialize('demo_app');
    Application::roles($this->demoApp);

    $this->user = User::where('username', 'demo')->firstOrFail();
    $this->actingAs($this->user);
});

// The demo app's active version runs the chart "demo" 1.0.0
function chartedVersion(): AppVersion
{
    return AppVersion::factory()->create([
        'application_id' => test()->demoApp->id,
        'name' => '1.0.0',
        'status' => 'active',
        'settings' => ['helm_repo_name' => 'https://charts.example.com', 'chart_name' => 'demo', 'chart_version' => '1.0.0'],
    ]);
}

// What the chart's repository publishes: the demo chart 1.0.0 with the values and schema given
function publishChart(array $chart_values, ?array $schema = null): void
{
    Http::fake([
        'charts.example.com/index.yaml' => Http::response(ChartArchive::index('demo', ['1.0.0'])),
        'charts.example.com/demo-1.0.0.tgz' => Http::response(ChartArchive::make('demo', '1.0.0', $chart_values, [], $schema)),
    ]);
}

function demoPlan(array $additional_configs = []): AppPlan
{
    $plan = AppPlan::factory()->create(['application_id' => test()->demoApp->id]);

    if ($additional_configs) {
        $plan->updateSetting('additionalConfigs', $additional_configs);
    }

    return $plan->fresh();
}

function chartSettingsUrl(AppPlan $plan): string
{
    return "/admin/apps/{$plan->application->slug}/plans/{$plan->id}/configurations/chart-settings";
}

function addedSetting(string $name): array
{
    return [$name => ['name' => $name, 'type' => 'string', 'persistent' => false]];
}

it('lists the settings of the chart the plan runs, less the ones the plan has', function () {
    chartedVersion();
    publishChart(
        [
            'replicaCount' => 2,
            'ingress' => ['enabled' => true],
            // The demo app declares persistent-value and fake-config itself
            'persistent' => ['value' => 'x'],
            'fake' => ['config' => 'y'],
            'extra' => ['note' => 'z'],
        ],
        ['properties' => ['ingress' => ['properties' => ['enabled' => ['type' => 'boolean', 'description' => 'Serve over HTTPS']]]]],
    );
    $plan = demoPlan(addedSetting('extra-note'));

    $this->getJson(chartSettingsUrl($plan))
        ->assertOk()
        ->assertJsonPath('status', 'available')
        ->assertJsonCount(2, 'settings')
        ->assertJsonPath('settings.0.name', 'ingress-enabled')
        ->assertJsonPath('settings.0.path', 'ingress.enabled')
        ->assertJsonPath('settings.0.type', 'bool')
        ->assertJsonPath('settings.0.description', 'Serve over HTTPS')
        ->assertJsonPath('settings.1.name', 'replicaCount')
        ->assertJsonPath('settings.1.type', 'int')
        ->assertJsonPath('settings.1.default', 2);
});

it('downloads the chart once however often the list is asked for', function () {
    chartedVersion();
    publishChart(['replicaCount' => 2]);
    $plan = demoPlan();

    $this->getJson(chartSettingsUrl($plan))->assertOk()->assertJsonPath('settings.0.name', 'replicaCount');
    $this->getJson(chartSettingsUrl($plan))->assertOk()->assertJsonPath('settings.0.name', 'replicaCount');

    // The repository's index, then the chart's package
    Http::assertSentCount(2);
});

it('says the list is unavailable when the plan has no chart to read', function () {
    AppVersion::factory()->create(['application_id' => $this->demoApp->id, 'name' => '1.0.0', 'status' => 'active']);

    $this->getJson(chartSettingsUrl(demoPlan()))
        ->assertOk()
        ->assertExactJson(['status' => 'unavailable', 'settings' => []]);
});

it('says the list is unavailable when the chart can not be downloaded, and does not ask again for a while', function () {
    chartedVersion();
    Http::fake(['charts.example.com/*' => Http::response('', 500)]);
    $plan = demoPlan();

    $this->getJson(chartSettingsUrl($plan))->assertOk()->assertJsonPath('status', 'unavailable');
    $this->getJson(chartSettingsUrl($plan))->assertOk()->assertJsonPath('status', 'unavailable');

    Http::assertSentCount(1);
});

it('gives a bulk edit the settings all the plans have, less the names any of them has', function () {
    chartedVersion();
    publishChart(['replicaCount' => 2, 'ingress' => ['enabled' => true], 'extra' => ['note' => 'z']]);
    $plain = demoPlan();
    $with_note = demoPlan(addedSetting('extra-note'));

    $this->getJson("/admin/apps/{$this->demoApp->slug}/plans/bulk-edit/configurations/chart-settings?plans[]={$plain->id}&plans[]={$with_note->id}")
        ->assertOk()
        ->assertJsonPath('status', 'available')
        ->assertJsonPath('settings.*.name', ['ingress-enabled', 'replicaCount']);
});

it('does not give the list of a plan that belongs to another app', function () {
    chartedVersion();
    $other = AppPlan::factory()->create();

    $this->getJson("/admin/apps/{$this->demoApp->slug}/plans/{$other->id}/configurations/chart-settings")->assertNotFound();
});
