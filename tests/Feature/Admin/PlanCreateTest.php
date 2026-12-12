<?php

use App\Application;
use App\AppPlan;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestSupports;
use Tests\TestCase;

/**
 * A plan is created with a name alone: it has no description to ask for, and so none to require later.
 */
uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    (new TestSupports)->seed();

    $this->admin = User::find(1);
    $this->application = Application::factory()->create(['slug' => 'create-app']);
    $this->base = "/admin/apps/{$this->application->slug}/plans";
});

it('creates a plan from a name alone', function () {
    $this->actingAs($this->admin)->post($this->base, ['name' => 'Small'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $plan = AppPlan::where('application_id', $this->application->id)->where('name', 'Small')->firstOrFail();

    expect($plan->description)->toBeNull();
});

it('still asks for the name', function () {
    $this->actingAs($this->admin)->post($this->base, [])->assertSessionHasErrors('name');
});

it('saves a plan that was created without a description', function () {
    $this->actingAs($this->admin)->post($this->base, ['name' => 'Small'])->assertSessionHasNoErrors();
    $plan = AppPlan::where('name', 'Small')->firstOrFail();

    $this->actingAs($this->admin)->post("{$this->base}/{$plan->id}", [
        'name' => 'Smaller', 'server_type' => 'separate', 'domain_enabled' => false,
    ])->assertSessionHasNoErrors();

    expect($plan->fresh()->name)->toBe('Smaller')->and($plan->fresh()->description)->toBeNull();
});

it('opens the add plan form for the plan list the readiness checklist links to', function () {
    $this->actingAs($this->admin)->get("{$this->base}?add=1")
        ->assertInertia(fn ($page) => $page->where('add', true));

    $this->actingAs($this->admin)->get($this->base)
        ->assertInertia(fn ($page) => $page->where('add', false));
});
