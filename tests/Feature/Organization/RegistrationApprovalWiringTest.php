<?php

// Phase 3 of docs/plans/self-registration.md: when an organization asks to approve the people who
// register (`registration.require_approval`), the link keeps what was typed in for an administrator
// instead of making the account. RegistrationApprovalsTest covers the steps themselves; these are the
// ways in to them from the registration link.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgRegistrationNeedsApproval;
use App\Notifications\OrgUserSelfRegistered;
use App\Organization;
use App\OrgUserRegistration;
use App\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Role;
use Tests\Support\TestSupports;

function wiringApp(Organization $organization): AppInstance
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

/** Fills in the form the verified link leads to, as the person would */
function wiringSubmit(OrgUserRegistration $registration, string $username = 'newperson')
{
    return test()->post('/public/org/demo/register/verify/'.$registration->plainToken, [
        'username' => $username,
        'first_name' => 'New',
        'last_name' => 'Person',
        'phone_number' => '555-0100',
    ]);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    wiringApp($this->organization);

    $this->admin = User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'theadmin']);
    Role::findOrCreate('organization_admin');
    $this->admin->assignRole('organization_admin');

    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
});

function requireApproval(Organization $organization): void
{
    $organization->updateSetting('registration.require_approval', true);
    $organization->save();
}

it('makes the account straight away when the organization has not asked to approve', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');

    wiringSubmit($registration)->assertRedirectContains('/public/setpassword/');

    expect(User::where('username', 'newperson')->exists())->toBeTrue();
    Notification::assertNothingSentTo($this->admin);
});

it('keeps the details and makes no account when the organization asks to approve', function () {
    requireApproval($this->organization);
    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');

    wiringSubmit($registration)->assertRedirect('/public/org/demo/register/awaiting');

    expect(User::where('username', 'newperson')->exists())->toBeFalse();

    $waiting = $registration->fresh();
    expect($waiting->status)->toBe(OrgUserRegistration::AWAITING_APPROVAL)
        ->and($waiting->details)->toMatchArray(['username' => 'newperson', 'first_name' => 'New', 'last_name' => 'Person', 'phone_number' => '555-0100'])
        ->and($waiting->submitted_at)->not->toBeNull();
});

it('tells the administrators about the registration that waits, and welcomes nobody yet', function () {
    requireApproval($this->organization);
    $this->organization->updateSetting('registration.notify_admins', true);
    $this->organization->save();

    wiringSubmit(OrgUserRegistration::generate($this->organization, 'newperson@example.com'));

    Notification::assertSentTo($this->admin, OrgRegistrationNeedsApproval::class);
    Notification::assertNotSentTo($this->admin, OrgUserSelfRegistered::class);
    Notification::assertNothingSentTo(
        (new AnonymousNotifiable)->route('mail', 'newperson@example.com'),
    );
    Notification::assertNotSentTo(
        (new AnonymousNotifiable)->route('mail', 'newperson@example.com'),
        OrgRegistrationComplete::class,
    );
});

it('does not let the same link make the account while it waits', function () {
    requireApproval($this->organization);
    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');
    wiringSubmit($registration);

    // The organization stops asking, or the form is sent again: either way the link is spent
    $this->organization->updateSetting('registration.require_approval', false);
    $this->organization->save();

    wiringSubmit($registration, 'another')->assertRedirect('/public/org/demo/register/verify/'.$registration->plainToken);

    expect(User::whereIn('username', ['newperson', 'another'])->exists())->toBeFalse()
        ->and($registration->fresh()->details['username'])->toBe('newperson');
});

it('sends someone who opens the link again to the page that says they wait', function () {
    requireApproval($this->organization);
    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');
    wiringSubmit($registration);

    $this->get('/public/org/demo/register/verify/'.$registration->plainToken)
        ->assertRedirect('/public/org/demo/register/awaiting');
});

it('shows the page that says an administrator has yet to answer', function () {
    $this->get('/public/org/demo/register/awaiting')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegisterAwaiting')
            ->where('organization.slug', 'demo')
            ->where('days', (int) config('registration.approval_days')));
});

it('keeps one place in the queue for an address that asks again', function () {
    requireApproval($this->organization);
    wiringSubmit(OrgUserRegistration::generate($this->organization, 'newperson@example.com'));

    // A second link to the same address, used while the first registration still waits
    $second = OrgUserRegistration::generate($this->organization, 'newperson@example.com');
    wiringSubmit($second, 'secondtry')->assertRedirect('/public/org/demo/register/awaiting');

    expect(OrgUserRegistration::where('email', 'newperson@example.com')->count())->toBe(1)
        ->and(OrgUserRegistration::where('email', 'newperson@example.com')->first()->details['username'])->toBe('newperson');
});

it('still checks the details before keeping them', function () {
    requireApproval($this->organization);
    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');

    $this->post('/public/org/demo/register/verify/'.$registration->plainToken, ['username' => 'Not Valid', 'first_name' => '', 'last_name' => ''])
        ->assertSessionHasErrors(['username', 'first_name', 'last_name']);

    expect($registration->fresh()->status)->toBe(OrgUserRegistration::PENDING);
});

it('does not keep a registration for a username that is taken', function () {
    requireApproval($this->organization);
    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');

    wiringSubmit($registration, 'theadmin')->assertSessionHasErrors('username');

    expect($registration->fresh()->status)->toBe(OrgUserRegistration::PENDING);
});
