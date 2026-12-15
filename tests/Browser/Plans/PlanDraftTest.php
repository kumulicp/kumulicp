<?php

use App\Application;
use App\AppPlan;
use App\AppVersion;
use App\User;
use Tests\Support\TestSupports;

// ---------------------------------------------------------------------------
// The draft of a plan for its next version, on the plan's Configurations tab
// ---------------------------------------------------------------------------

describe('Plan draft', function () {
    beforeEach(function () {
        $this->actingAs(User::where('username', 'demo')->firstOrFail());
        (new TestSupports)->activateDemoApp();
        $this->demoApp = Application::where('slug', 'demo_app')->first();
        $this->plan = AppPlan::factory()->create(['name' => 'Draft Plan', 'application_id' => $this->demoApp->id, 'archive' => false]);
        AppVersion::factory()->create([
            'application_id' => $this->demoApp->id,
            'version_group_id' => $this->plan->versionGroup()->id,
            'name' => '9.9.9',
            'status' => 'testing',
        ]);
        $this->url = "/admin/apps/demo_app/plans/{$this->plan->id}/configurations";
    });

    it('offers a draft for a version that is not enabled, and edits it apart from the live plan', function () {
        visit($this->url)
            ->assertSee('Create draft')
            ->assertDontSee('Editing the draft')
            ->click('#create-draft')
            ->assertSee('Editing the draft for 9.9.9')
            ->assertSee('It is published when 9.9.9 is enabled.');

        expect($this->plan->draft()->first()->targetVersion->name)->toBe('9.9.9');
    });

    it('discards the draft and goes back to the live plan', function () {
        visit($this->url)
            ->click('#create-draft')
            ->assertSee('Editing the draft for 9.9.9')
            ->click('#discard-draft')
            ->click('#confirm-discard-draft')
            ->assertDontSee('Editing the draft')
            ->assertSee('Create draft');

        expect($this->plan->draft()->exists())->toBeFalse();
    });
});
