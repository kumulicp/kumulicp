<?php

use App\Support\InstanceSettings\PlanSettingsForm;
use App\User;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * What the plan's configuration page is given (docs/app-plan-settings-plan.md, Slice 3): every setting with a label
 * and a group, the groups with the titles the instance page uses, and how many apps keep a value of their own.
 */
beforeEach(function () {
    (new TestSupports)->seed();
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();

    $this->user = User::where('username', 'demo')->firstOrFail();
});

function planPageUrl($app_instance, string $path = 'configurations'): string
{
    return "/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan->id}/{$path}";
}

it('gives every setting a label and a group, those the plan added included', function () {
    $app_instance = Fixtures::instance([], [], ['extra-note' => ['name' => 'extra-note', 'type' => 'string', 'persistent' => false]]);

    $this->actingAs($this->user)->get(planPageUrl($app_instance))
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Applications/Plans/PlanConfigurations')
            ->where('configs.plain.label', fn ($label) => is_string($label) && $label !== '')
            ->where('configs.plain.group', fn ($group) => is_string($group) && $group !== '')
            ->where('configs.extra-note.origin', 'plan')
            ->where('configs.extra-note.group', 'extra')
            ->where('configs.extra-note.additional', true)
        );
});

it('lists each group once, in the order the settings first appear, with the instance page\'s titles', function () {
    $groups = PlanSettingsForm::groups([
        'a' => ['group' => 'resources'], 'b' => ['group' => 'general'], 'c' => ['group' => 'resources'], 'd' => ['group' => 'unknown-kind'],
    ]);

    expect($groups)->toBe([
        ['id' => 'resources', 'title' => __('admin.instance_settings.groups.resources')],
        ['id' => 'general', 'title' => __('admin.instance_settings.groups.general')],
        ['id' => 'unknown-kind', 'title' => 'Unknown Kind'],
    ]);
});

it('says how many apps are on the plan and how many keep their own value of each setting', function () {
    $app_instance = Fixtures::instance([], ['override' => ['plain' => 'pinned']]);

    $this->actingAs($this->user)->get(planPageUrl($app_instance))
        ->assertInertia(fn ($page) => $page
            ->where('keeping.apps', 1)
            ->where('keeping.own', ['plain' => 1])
        );
});

it('lists the apps that keep their own value of a setting, with a link to each', function () {
    $app_instance = Fixtures::instance([], ['override' => ['plain' => 'pinned']]);

    $this->actingAs($this->user)->getJson(planPageUrl($app_instance, 'configurations/plain/instances'))
        ->assertOk()
        ->assertJsonPath('0.id', $app_instance->id)
        ->assertJsonPath('0.kind', 'pin')
        ->assertJsonPath('0.url', route('organizations.app.edit', ['organization' => $app_instance->organization_id, 'app' => $app_instance->id]));

    $this->actingAs($this->user)->getJson(planPageUrl($app_instance, 'configurations/fixed/instances'))->assertOk()->assertExactJson([]);
});

it('does not list the apps of another app\'s plan', function () {
    $app_instance = Fixtures::instance();

    $this->actingAs($this->user)->getJson("/admin/apps/not-the-app/plans/{$app_instance->plan->id}/configurations/plain/instances")->assertNotFound();
});
