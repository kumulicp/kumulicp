<?php

use App\AppChart;
use App\Application;
use App\AppPlan;
use App\AppVersion;
use App\Enums\VersionTestRunStatus;
use App\Support\PlanHistory\PlanDrafts;
use App\Support\VersionTesting\VersionFingerprint;
use App\User;
use App\VersionTestRun;
use Tests\Support\TestSupports;

/**
 * Enabling a version publishes the plan drafts made for it (docs/plan-config-drafts-plan.md, section 2), in the same
 * transaction, and not while one has fallen behind its live plan.
 */
beforeEach(function () {
    (new TestSupports)->seed();

    $this->actingAs(User::find(1));

    $this->application = Application::factory()->create();
    $this->group = AppChart::factory()->default()->for($this->application)->create()->defaultVersionGroup();
    $this->plan = AppPlan::factory()->create(['application_id' => $this->application->id, 'settings' => ['configurations' => ['replicas' => 1]]]);
    $this->other_plan = AppPlan::factory()->create(['application_id' => $this->application->id, 'settings' => ['configurations' => ['replicas' => 1]]]);

    $this->live = AppVersion::factory()->create(['application_id' => $this->application->id, 'version_group_id' => $this->group->id, 'name' => '1.0', 'status' => 'active']);
    $this->next = AppVersion::factory()->create(['application_id' => $this->application->id, 'version_group_id' => $this->group->id, 'name' => '2.0', 'status' => 'deactivated']);
    $this->url = "/admin/apps/{$this->application->slug}/versions/{$this->next->id}";

    $run = new VersionTestRun;
    $run->application_id = $this->application->id;
    $run->app_version_id = $this->next->id;
    $run->status = VersionTestRunStatus::PASSED;
    $run->fingerprint = (new VersionFingerprint)->for($this->next);
    $run->finished_at = now();
    $run->save();
});

function draftFor(AppPlan $plan, AppVersion $version, int $replicas): void
{
    $draft = app(PlanDrafts::class)->create($plan, $version);
    $snapshot = $draft->snapshot;
    $snapshot['settings']['configurations']['replicas'] = $replicas;
    $draft->update(['snapshot' => $snapshot]);
}

it('publishes the drafts of the version with it, as a revision of each plan', function () {
    draftFor($this->plan, $this->next, 4);
    draftFor($this->other_plan, $this->next, 6);

    $this->get("{$this->url}/enable")->assertRedirect($this->url)->assertSessionHas('success', 'Version 2.0 set to default; 2 plan drafts published');

    expect($this->next->fresh()->status)->toBe('active')
        ->and($this->live->fresh()->status)->toBe('deactivated')
        ->and($this->plan->fresh()->setting('configurations.replicas'))->toBe(4)
        ->and($this->other_plan->fresh()->setting('configurations.replicas'))->toBe(6)
        ->and($this->plan->draft()->exists())->toBeFalse()
        ->and($this->plan->revisions()->reorder('number', 'desc')->first()->source)->toBe('publish');
});

it('leaves drafts for other versions where they are', function () {
    $later = AppVersion::factory()->create(['application_id' => $this->application->id, 'version_group_id' => $this->group->id, 'name' => '3.0', 'status' => 'deactivated']);
    draftFor($this->plan, $later, 9);

    $this->get("{$this->url}/enable")->assertSessionHas('success', 'Version 2.0 set to default');

    expect($this->plan->draft()->first()->target_version_id)->toBe($later->id)
        ->and($this->plan->fresh()->setting('configurations.replicas'))->toBe(1);
});

it('does not enable the version while a draft is behind its live plan', function () {
    draftFor($this->plan, $this->next, 4);
    draftFor($this->other_plan, $this->next, 6);
    $this->plan->updateSetting('configurations.hotfix', true);

    $this->get("{$this->url}/enable")->assertRedirect($this->url)->assertSessionHas('error');

    expect($this->next->fresh()->status)->toBe('deactivated')
        ->and($this->live->fresh()->status)->toBe('active')
        ->and($this->other_plan->fresh()->setting('configurations.replicas'))->toBe(1)
        ->and($this->other_plan->draft()->exists())->toBeTrue();
});

it('lists the drafts on the version page, and which are behind', function () {
    draftFor($this->plan, $this->next, 4);
    draftFor($this->other_plan, $this->next, 6);
    $this->other_plan->updateSetting('configurations.hotfix', true);

    $this->get($this->url)->assertInertia(fn ($page) => $page
        ->has('drafts', 2)
        ->where('drafts.0.plan', $this->plan->name)
        ->where('drafts.0.behind', false)
        ->where('drafts.1.behind', true));
});

it('lists no drafts on an enabled version', function () {
    $this->get("/admin/apps/{$this->application->slug}/versions/{$this->live->id}")->assertInertia(fn ($page) => $page->where('drafts', []));
});
