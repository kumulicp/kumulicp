<?php

use App\User;
use Tests\Support\Applications\PrecedenceFixtures as Fixtures;
use Tests\Support\TestSupports;

/**
 * What the plan's configuration pages are given for the button that inserts a predefined value
 * (docs/predefined-setting-values-plan.md, Slice 4).
 */
beforeEach(function () {
    (new TestSupports)->seed();
    setupAccountManagerDriver('db');
    setupFakeServerInterfaces();

    $this->user = User::where('username', 'demo')->firstOrFail();
});

it('lists the predefined values on the plan\'s page, with a label, a description and an example', function () {
    $app_instance = Fixtures::instance();
    $url = "/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan->id}/configurations";

    $this->actingAs($this->user)->get($url)
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Applications/Plans/PlanConfigurations')
            ->where('predefinedValues.0.token', 'url')
            ->where('predefinedValues.0.label', __('admin.predefined_values.tokens.url.label'))
            ->where('predefinedValues.0.example', fn ($example) => is_string($example) && $example !== '')
            ->has('predefinedValues', count(App\Support\InstanceSettings\PredefinedValues::all()))
        );
});

it('keeps the page\'s own settings as they were', function () {
    $app_instance = Fixtures::instance(['plain' => '{url}/site']);
    $url = "/admin/apps/{$app_instance->application->slug}/plans/{$app_instance->plan->id}/configurations";

    // The plan's page shows the text as the plan holds it, not what an app has
    $this->actingAs($this->user)->get($url)
        ->assertInertia(fn ($page) => $page->where('configs.plain.value', '{url}/site'));
});
