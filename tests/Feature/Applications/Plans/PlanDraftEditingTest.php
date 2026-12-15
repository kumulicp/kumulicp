<?php

use App\AppPlan;
use App\AppVersion;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\PlanHistory\PlanDrafts;
use App\User;
use Tests\Support\Applications\PlanSettingsDemoProfile;
use Tests\Support\TestSupports;

/**
 * Editing a plan's draft for its next version, and the draft's own actions (docs/plan-config-drafts-plan.md,
 * sections 2 and 4): the form saves to the copy it was opened on, and never to the other.
 */
beforeEach(function () {
    (new TestSupports)->seed();

    ApplicationFacade::register(new PlanSettingsDemoProfile);

    $this->user = User::where('username', 'demo')->firstOrFail();
    $this->actingAs($this->user);
    $this->application = ApplicationFacade::initialize('plan_settings_demo');
    $this->plan = AppPlan::factory()->create(['application_id' => $this->application->id]);
    $this->url = "/admin/apps/{$this->application->slug}/plans/{$this->plan->id}";

    $group = $this->plan->versionGroup();
    $this->live = AppVersion::factory()->create(['application_id' => $this->application->id, 'version_group_id' => $group->id, 'name' => '1.0.0', 'status' => 'active']);
    $this->next = AppVersion::factory()->create(['application_id' => $this->application->id, 'version_group_id' => $group->id, 'name' => '2.0.0', 'status' => 'testing']);
});

function makeDraft($test): void
{
    $test->post("{$test->url}/draft", ['version_id' => $test->next->id])->assertRedirect("{$test->url}/configurations?for=draft");
}

it('makes a draft for a version that is not enabled, and says what the editor can offer', function () {
    $this->get("{$this->url}/configurations")
        ->assertInertia(fn ($page) => $page
            ->where('copy', 'live')
            ->where('drafts.draft', null)
            ->where('drafts.live_version', '1.0.0')
            ->where('drafts.candidates', [['id' => $this->next->id, 'name' => '2.0.0']]));

    makeDraft($this);

    $this->get("{$this->url}/configurations?for=draft")
        ->assertInertia(fn ($page) => $page
            ->where('copy', 'draft')
            ->where('drafts.draft.version.name', '2.0.0')
            ->where('drafts.draft.enabled', false)
            ->where('drafts.candidates', []));
});

it('saves the form to the draft and leaves the live plan, and its history, as they are', function () {
    makeDraft($this);
    $revisions = $this->plan->revisions()->count();

    $this->put("{$this->url}/configurations", ['for' => 'draft', 'configurations' => ['text' => 'for 2.0.0', 'count' => '9']])
        ->assertRedirect("{$this->url}/configurations?for=draft");

    $draft = $this->plan->draft()->first();
    expect($draft->snapshot['settings']['configurations'])->toMatchArray(['text' => 'for 2.0.0', 'count' => 9])
        ->and($this->plan->fresh()->setting('configurations.text'))->not->toBe('for 2.0.0')
        ->and($this->plan->revisions()->count())->toBe($revisions);

    // The page for the draft shows what the draft holds
    $this->get("{$this->url}/configurations?for=draft")
        ->assertInertia(fn ($page) => $page->where('configs.text.value', 'for 2.0.0'));
});

it('saves the live form to the live plan, and leaves the draft as it is', function () {
    makeDraft($this);
    $before = $this->plan->draft()->first()->snapshot;

    $this->put("{$this->url}/configurations", ['configurations' => ['text' => 'live']])->assertRedirect("{$this->url}/configurations");

    expect($this->plan->fresh()->setting('configurations.text'))->toBe('live')
        ->and($this->plan->draft()->first()->snapshot)->toBe($before);
});

it('does not save a form for a draft that is gone to the live plan', function () {
    $this->put("{$this->url}/configurations", ['for' => 'draft', 'configurations' => ['text' => 'lost']])->assertNotFound();

    expect($this->plan->fresh()->setting('configurations.text'))->not->toBe('lost');

    $this->get("{$this->url}/configurations?for=draft")->assertRedirect("{$this->url}/configurations");
});

it('refuses a second draft, and a version of another app', function () {
    makeDraft($this);

    $this->post("{$this->url}/draft", ['version_id' => $this->next->id])->assertSessionHas('error');

    $foreign = AppVersion::factory()->create(['application_id' => AppPlan::factory()->create()->application_id, 'status' => 'testing']);
    $this->post("{$this->url}/draft", ['version_id' => $foreign->id])->assertNotFound();
});

it('points the draft at another version and discards it', function () {
    makeDraft($this);
    $newer = AppVersion::factory()->create(['application_id' => $this->application->id, 'version_group_id' => $this->plan->versionGroup()->id, 'name' => '2.0.1', 'status' => 'testing']);

    $this->put("{$this->url}/draft", ['version_id' => $newer->id])->assertSessionHas('success');
    expect($this->plan->draft()->first()->target_version_id)->toBe($newer->id);

    $this->delete("{$this->url}/draft")->assertRedirect("{$this->url}/configurations")->assertSessionHas('success');
    expect($this->plan->draft()->exists())->toBeFalse();
});

it('tells a rebase what both sides changed, and takes the side it is told', function () {
    makeDraft($this);
    $this->put("{$this->url}/configurations", ['for' => 'draft', 'configurations' => ['text' => 'draft text']]);
    $this->put("{$this->url}/configurations", ['configurations' => ['text' => 'live text']]);

    $this->getJson("{$this->url}/draft")
        ->assertOk()
        ->assertJsonPath('draft.live_changes', 1)
        ->assertJsonCount(1, 'conflicts')
        ->assertJsonPath('conflicts.0.path', 'settings.configurations.text')
        ->assertJsonPath('conflicts.0.from', 'live text')
        ->assertJsonPath('conflicts.0.to', 'draft text');

    $this->postJson("{$this->url}/draft/rebase")->assertOk()->assertJsonPath('rebased', false)->assertJsonPath('conflicts', ['settings.configurations.text']);

    $this->postJson("{$this->url}/draft/rebase", ['take' => ['settings.configurations.text' => 'draft']])
        ->assertOk()
        ->assertJsonPath('rebased', true)
        ->assertJsonPath('draft.live_changes', 0);
    expect($this->plan->draft()->first()->snapshot['settings']['configurations']['text'])->toBe('draft text');
});

it('publishes a draft only once its version is enabled', function () {
    makeDraft($this);
    $this->put("{$this->url}/configurations", ['for' => 'draft', 'configurations' => ['text' => 'for 2.0.0']]);

    $this->post("{$this->url}/draft/publish")->assertRedirect("{$this->url}/configurations?for=draft")->assertSessionHas('error');
    expect($this->plan->fresh()->setting('configurations.text'))->not->toBe('for 2.0.0');

    $this->next->update(['status' => 'active']);
    $this->post("{$this->url}/draft/publish")->assertRedirect("{$this->url}/configurations")->assertSessionHas('success');

    expect($this->plan->fresh()->setting('configurations.text'))->toBe('for 2.0.0')
        ->and($this->plan->draft()->exists())->toBeFalse()
        ->and($this->plan->revisions()->reorder('number', 'desc')->first()->source)->toBe('publish');
});

it('does not give another plans draft', function () {
    $other = AppPlan::factory()->create(['application_id' => $this->application->id]);

    $this->getJson("{$this->url}/draft")->assertNotFound();
    $this->getJson("/admin/apps/{$this->application->slug}/plans/{$other->id}/draft")->assertNotFound();
    expect(app(PlanDrafts::class)->summary($other)['draft'])->toBeNull();
});
