<?php

// Phase 3 of docs/plans/self-registration.md: one page for what an organization decides about people
// registering themselves, at /settings/registration.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Organization;
use App\User;
use Illuminate\Support\Facades\Facade;
use Tests\Support\TestSupports;

/**
 * An app of the organization. $allowed is whether its plan lets it hand out the link, $on whether the
 * organization has switched that on for it.
 */
function settingsPageApp(Organization $organization, string $name, bool $allowed = true, bool $on = true): AppInstance
{
    $application = Application::factory()->create(['name' => $name]);
    $role = AppRole::factory()->create(['application_id' => $application->id]);
    $version = AppVersion::factory()->create([
        'application_id' => $application->id,
        'roles' => ['order' => [$role->id], 'default_user_groups' => [$role->id]],
    ]);
    $plan = AppPlan::factory()->create(['application_id' => $application->id]);
    $plan->settings = array_merge($plan->settings, ['self_registration_enabled' => $allowed]);
    $plan->save();

    return AppInstance::factory()->create([
        'organization_id' => $organization->id,
        'application_id' => $application->id,
        'version_id' => $version->id,
        'plan_id' => $plan->id,
        'settings' => ['self_registration_enabled' => $on],
    ]);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    $this->actingAs(User::where('username', 'demo')->firstOrFail());
});

it('shows the link, whether it is open, and what it gives access to', function () {
    settingsPageApp($this->organization, 'Files');
    settingsPageApp($this->organization, 'Mail', on: false);

    $this->get('/settings/registration')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Organization/Settings/Registration/RegistrationSettings')
            ->where('registration_url', route('public.org.register', ['organization' => 'demo']))
            ->where('open', true)
            ->has('apps', 2)
            ->where('apps.0.name', 'Files')
            ->where('apps.0.enabled', true)
            ->where('apps.1.name', 'Mail')
            ->where('apps.1.enabled', false)
            ->where('apps.0.url', '/apps/'.AppInstance::where('organization_id', 1)->orderBy('id')->first()->id.'/edit'));
});

it('says the link is closed when no app gives access through it', function () {
    settingsPageApp($this->organization, 'Mail', on: false);

    $this->get('/settings/registration')
        ->assertInertia(fn ($page) => $page->where('open', false));
});

it('leaves out the apps that could not give access through the link', function () {
    settingsPageApp($this->organization, 'Files');
    settingsPageApp($this->organization, 'Accounting', allowed: false);

    $this->get('/settings/registration')
        ->assertInertia(fn ($page) => $page->has('apps', 1)->where('apps.0.name', 'Files'));
});

it('does not list another organization\'s apps', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    settingsPageApp($other, 'Their files');

    $this->get('/settings/registration')
        ->assertInertia(fn ($page) => $page->has('apps', 0)->where('open', false));
});

it('starts with nobody told and nothing to approve', function () {
    $this->get('/settings/registration')
        ->assertInertia(fn ($page) => $page->where('settings.notify_admins', false)->where('settings.require_approval', false));
});

it('keeps what was chosen', function () {
    $this->put('/settings/registration', ['notify_admins' => true, 'require_approval' => true])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organization.settings.registration'));

    $organization = Organization::find(1);
    expect($organization->setting('registration.notify_admins'))->toBeTrue()
        ->and($organization->setting('registration.require_approval'))->toBeTrue();

    $this->get('/settings/registration')
        ->assertInertia(fn ($page) => $page->where('settings.notify_admins', true)->where('settings.require_approval', true));
});

it('keeps each choice on its own', function () {
    $this->put('/settings/registration', ['notify_admins' => true, 'require_approval' => false])->assertSessionHasNoErrors();

    $organization = Organization::find(1);
    expect($organization->setting('registration.notify_admins'))->toBeTrue()
        ->and($organization->setting('registration.require_approval'))->toBeFalse();
});

it('keeps what else the organization has in its settings', function () {
    $organization = Organization::find(1);
    $organization->updateSetting('include_in_parent_invoice', true);
    $organization->save();

    // The next request starts from the organization as it is stored now, not as it was when the test began
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();
    $this->actingAs(User::where('username', 'demo')->firstOrFail());

    $this->put('/settings/registration', ['notify_admins' => true, 'require_approval' => false])->assertSessionHasNoErrors();

    expect(Organization::find(1)->setting('include_in_parent_invoice'))->toBeTrue();
});

it('changes only the organization of whoever saves it', function () {
    $other = Organization::factory()->create(['slug' => 'other']);

    $this->put('/settings/registration', ['notify_admins' => true, 'require_approval' => true])->assertSessionHasNoErrors();

    expect($other->fresh()->setting('registration.notify_admins'))->toBeNull();
});

it('asks for both choices, as yes or no', function (array $payload, array $errors) {
    $this->put('/settings/registration', $payload)->assertSessionHasErrors($errors);
})->with([
    'nothing' => [[], ['notify_admins', 'require_approval']],
    'only one' => [['notify_admins' => true], ['require_approval']],
    'something else than yes or no' => [['notify_admins' => 'maybe', 'require_approval' => true], ['notify_admins']],
]);

it('is for someone who is signed in', function () {
    auth()->logout();

    $this->get('/settings/registration')->assertRedirect('/login');
    $this->put('/settings/registration', ['notify_admins' => true, 'require_approval' => true])->assertRedirect('/login');
});

it('is not there in a single-organization install', function () {
    useSingleTenancy();

    $this->get('/settings/registration')->assertNotFound();
    $this->put('/settings/registration', ['notify_admins' => true, 'require_approval' => true])->assertNotFound();
});
