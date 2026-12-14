<?php

use App\AppPlan;
use App\Support\Facades\Application;
use App\Support\PlanHistory\PlanRevisionDiff;
use App\User;
use Tests\Support\Applications\DemoAppProfile;
use Tests\Support\TestSupports;

/**
 * The plan's history page (docs/plan-config-drafts-plan.md, section 5): the states the plan has been left in, what
 * each changed, and what each differs from the plan as it is now.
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

    $this->plan = AppPlan::factory()->create(['application_id' => $this->demoApp->id]);
});

function historyUrl(AppPlan $plan, string $path = ''): string
{
    return "/admin/apps/{$plan->application->slug}/plans/{$plan->id}/history".$path;
}

it('lists the revisions newest first, with who made each and how many settings it changed', function () {
    $this->plan->updateSetting('configurations.fake-config', false);

    $this->get(historyUrl($this->plan))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Applications/Plans/PlanHistory')
            ->has('revisions', 2)
            ->where('revisions.0.number', 2)
            ->where('revisions.0.current', true)
            ->where('revisions.0.user', $this->user->name)
            ->where('revisions.0.changed_count', 1)
            ->where('revisions.1.number', 1)
            ->where('revisions.1.source', 'created')
            ->where('revisions.1.current', false)
            ->where('plan.tabs.history', true)
        );
});

it('shows what a revision changed from the one before it', function () {
    $this->plan->updateSetting('configurations.fake-config', false);
    [$created, $edited] = $this->plan->revisions()->get();

    $this->getJson(historyUrl($this->plan, "/{$edited->id}"))
        ->assertOk()
        ->assertExactJson(['rows' => [[
            'path' => 'settings.configurations.fake-config',
            'label' => 'Fake Config',
            'from' => 'true',
            'to' => 'false',
            'hidden' => false,
        ]]]);

    // The state it was first kept in has nothing before it
    $this->getJson(historyUrl($this->plan, "/{$created->id}"))->assertOk()->assertExactJson(['rows' => []]);
});

it('compares a revision with the plan as it is now', function () {
    $this->plan->updateSetting('configurations.fake-config', false);
    $first = $this->plan->revisions()->first();

    $this->getJson(historyUrl($this->plan, "/{$first->id}?against=current"))
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.from', 'true')
        ->assertJsonPath('rows.0.to', 'false');

    $this->plan->updateSetting('configurations.fake-config', true);

    $this->getJson(historyUrl($this->plan, "/{$first->id}?against=current"))->assertOk()->assertExactJson(['rows' => []]);
});

it('never shows the value of a password, only that it changed', function () {
    $this->plan->updateSetting('additionalConfigs', ['db-password' => ['name' => 'db-password', 'type' => 'password', 'persistent' => false]]);
    $this->plan->updateSetting('configurations.db-password', 'ciphertext-one');
    $this->plan->updateSetting('configurations.db-password', 'ciphertext-two');
    $latest = $this->plan->revisions()->reorder('number', 'desc')->first();

    $response = $this->getJson(historyUrl($this->plan, "/{$latest->id}"))->assertOk();

    $response
        ->assertJsonPath('rows.0.path', 'settings.configurations.db-password')
        ->assertJsonPath('rows.0.from', PlanRevisionDiff::HIDDEN)
        ->assertJsonPath('rows.0.to', PlanRevisionDiff::HIDDEN)
        ->assertJsonPath('rows.0.hidden', true);
    expect($response->getContent())->not->toContain('ciphertext');
});

it('does not give the revision of another plan, or the history of a plan of another app', function () {
    $other = AppPlan::factory()->create(['application_id' => $this->demoApp->id]);
    $revision = $other->revisions()->first();

    $this->getJson(historyUrl($this->plan, "/{$revision->id}"))->assertNotFound();

    $foreign = AppPlan::factory()->create();
    $this->get("/admin/apps/{$this->demoApp->slug}/plans/{$foreign->id}/history")->assertNotFound();
});
