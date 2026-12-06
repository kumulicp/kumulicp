<?php

// Phase 3 of docs/plans/self-registration.md: the card on the dashboard where an organization's
// administrators see who waits for their approval and let them in or turn them down.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgRegistrationRejected;
use App\Organization;
use App\OrgUserRegistration;
use App\Services\Organization\RegistrationApprovals;
use App\User;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Notification;
use Tests\Support\TestSupports;

function dashboardApp(Organization $organization): AppInstance
{
    $application = Application::factory()->create(['name' => 'Files']);
    $role = AppRole::factory()->create(['application_id' => $application->id]);
    $version = AppVersion::factory()->create([
        'application_id' => $application->id,
        'roles' => ['order' => [$role->id], 'default_user_groups' => [$role->id]],
    ]);
    $plan = AppPlan::factory()->create(['application_id' => $application->id]);
    $plan->settings = array_merge($plan->settings, ['self_registration_enabled' => true]);
    $plan->save();

    return AppInstance::factory()->create([
        'organization_id' => $organization->id,
        'application_id' => $application->id,
        'version_id' => $version->id,
        'plan_id' => $plan->id,
        'settings' => ['self_registration_enabled' => true],
    ]);
}

/** Someone who registered and waits, as the registration page leaves them */
function dashboardWaiting(Organization $organization, string $username = 'newperson', ?string $first = 'New'): OrgUserRegistration
{
    $registration = OrgUserRegistration::generate($organization, $username.'@example.com');
    (new RegistrationApprovals($organization))->submit($registration, [
        'username' => $username,
        'first_name' => $first,
        'last_name' => 'Person',
    ]);

    return $registration->fresh();
}

/** The next request is made by this user, with nothing remembered about the one before */
function dashboardActingAs(User $user): void
{
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();
    test()->actingAs($user);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    dashboardApp($this->organization);
    $this->admin = User::where('username', 'demo')->firstOrFail();
    $this->actingAs($this->admin);
    Notification::fake();
});

// -- The list ----------------------------------------------------------------------------------------

it('lists who waits, the oldest first, with where to answer', function () {
    $first = dashboardWaiting($this->organization, 'first', 'First');
    $first->forceFill(['submitted_at' => now()->subDay()])->save();
    $second = dashboardWaiting($this->organization, 'second', 'Second');

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Organization/Dashboard/AccountDashboard')
            ->has('pending_registrations', 2)
            ->where('pending_registrations.0.id', $first->id)
            ->where('pending_registrations.0.name', 'First Person')
            ->where('pending_registrations.0.email', 'first@example.com')
            ->where('pending_registrations.0.username', 'first')
            ->where('pending_registrations.0.submitted_at', '1 day ago')
            ->where('pending_registrations.0.approve_url', route('organization.registration.approve', ['registration' => $first->id]))
            ->where('pending_registrations.0.reject_url', route('organization.registration.reject', ['registration' => $first->id]))
            ->where('pending_registrations.1.id', $second->id));
});

it('has nothing to list when nobody waits', function () {
    $this->get('/')->assertInertia(fn ($page) => $page->has('pending_registrations', 0));
});

it('leaves out a link that was sent and not used, and a registration that ran out', function () {
    OrgUserRegistration::generate($this->organization, 'unused@example.com');
    $expired = dashboardWaiting($this->organization, 'expired');
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->get('/')->assertInertia(fn ($page) => $page->has('pending_registrations', 0));
});

it('does not list another organization\'s registrations', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    dashboardWaiting($other, 'theirs');

    $this->get('/')->assertInertia(fn ($page) => $page->has('pending_registrations', 0));
});

it('is only for administrators', function () {
    dashboardWaiting($this->organization);
    $member = User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'member']);
    dashboardActingAs($member);

    $this->get('/')->assertInertia(fn ($page) => $page->has('pending_registrations', 0));
});

it('is not on the dashboard of a single-organization install', function () {
    dashboardWaiting($this->organization);
    useSingleTenancy();

    $this->get('/')->assertInertia(fn ($page) => $page->has('pending_registrations', 0));
});

// -- Answering ---------------------------------------------------------------------------------------

it('lets them in when approved, and says so', function () {
    $registration = dashboardWaiting($this->organization);

    $this->from('/')->post(route('organization.registration.approve', ['registration' => $registration->id]))
        ->assertRedirect('/')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', __('messages.org_registration.approved', ['name' => 'New Person']));

    $user = User::where('username', 'newperson')->firstOrFail();
    expect($user->email)->toBe('newperson@example.com')
        ->and(OrgUserRegistration::count())->toBe(0);
    Notification::assertSentTo($user, OrgRegistrationComplete::class);
});

it('turns them down, tells them and says so', function () {
    $registration = dashboardWaiting($this->organization);

    $this->from('/')->post(route('organization.registration.reject', ['registration' => $registration->id]))
        ->assertRedirect('/')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', __('messages.org_registration.rejected', ['name' => 'New Person']));

    expect(OrgUserRegistration::count())->toBe(0)
        ->and(User::where('username', 'newperson')->exists())->toBeFalse();
    Notification::assertSentOnDemand(OrgRegistrationRejected::class);
});

it('says why one cannot be approved, and keeps it to be turned down', function () {
    $registration = dashboardWaiting($this->organization);
    User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'newperson']);

    $this->from('/')->post(route('organization.registration.approve', ['registration' => $registration->id]))
        ->assertRedirect('/')
        ->assertSessionHasErrors(['approval' => __('messages.org_registration.approval_username_taken', ['username' => 'newperson'])]);

    expect(OrgUserRegistration::where('id', $registration->id)->exists())->toBeTrue();
});

it('says so when another administrator answered first', function () {
    $registration = dashboardWaiting($this->organization);
    (new RegistrationApprovals($this->organization))->reject($registration);

    $this->from('/')->post(route('organization.registration.approve', ['registration' => $registration->id]))
        ->assertSessionHasErrors(['approval' => __('messages.org_registration.approval_gone')]);
    $this->from('/')->post(route('organization.registration.reject', ['registration' => $registration->id]))
        ->assertSessionHasErrors(['approval' => __('messages.org_registration.approval_gone')]);
});

it('cannot answer another organization\'s registration, and is told it is gone', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    $theirs = dashboardWaiting($other, 'theirs');

    // The same answer as for one that was answered meanwhile, so it says nothing about other organizations
    $this->from('/')->post(route('organization.registration.approve', ['registration' => $theirs->id]))
        ->assertSessionHasErrors(['approval' => __('messages.org_registration.approval_gone')]);
    $this->from('/')->post(route('organization.registration.reject', ['registration' => $theirs->id]))
        ->assertSessionHasErrors(['approval' => __('messages.org_registration.approval_gone')]);

    expect(OrgUserRegistration::where('id', $theirs->id)->exists())->toBeTrue()
        ->and(User::where('username', 'theirs')->exists())->toBeFalse();
});

it('cannot be answered by someone who is not an administrator', function () {
    $registration = dashboardWaiting($this->organization);
    dashboardActingAs(User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'member']));

    $this->post(route('organization.registration.approve', ['registration' => $registration->id]))->assertForbidden();
    $this->post(route('organization.registration.reject', ['registration' => $registration->id]))->assertForbidden();

    expect(OrgUserRegistration::where('id', $registration->id)->exists())->toBeTrue()
        ->and(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('is for someone who is signed in', function () {
    $registration = dashboardWaiting($this->organization);
    auth()->logout();

    $this->post(route('organization.registration.approve', ['registration' => $registration->id]))->assertRedirect('/login');
});
