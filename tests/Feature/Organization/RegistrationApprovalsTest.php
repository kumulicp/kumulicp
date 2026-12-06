<?php

// Phase 3 of docs/plans/self-registration.md: an organization can ask to approve the people who register
// themselves. These are the steps a registration goes through once it waits for an administrator: kept
// with what was typed in, then made into an account or turned down. Nothing here is reached from a page yet.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Exceptions\RegistrationCannotBeApproved;
use App\NewUserCode;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgRegistrationNeedsApproval;
use App\Notifications\OrgRegistrationRejected;
use App\Organization;
use App\OrgUserRegistration;
use App\Services\Organization\RegistrationApprovals;
use App\User;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\Support\TestSupports;

function approvalApp(Organization $organization): AppInstance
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

function approvalAdmin(Organization $organization, string $username): User
{
    $admin = User::factory()->create(['organization_id' => $organization->id, 'username' => $username]);
    Role::findOrCreate('organization_admin');
    $admin->assignRole('organization_admin');

    return $admin;
}

function typedIn(array $overrides = []): array
{
    return array_merge(['username' => 'newperson', 'first_name' => 'New', 'last_name' => 'Person', 'phone_number' => '555-0100'], $overrides);
}

/** A registration that was submitted and waits for an administrator */
function waitingRegistration(Organization $organization, string $email = 'new@example.com', array $details = []): OrgUserRegistration
{
    $registration = OrgUserRegistration::generate($organization, $email);
    (new RegistrationApprovals($organization))->submit($registration, typedIn($details));

    return $registration->fresh();
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    $this->app_instance = approvalApp($this->organization);
    $this->approvals = new RegistrationApprovals($this->organization);
    $this->admin = approvalAdmin($this->organization, 'theadmin');

    Notification::fake();
});

// -- Waiting for an administrator ------------------------------------------------------------------

it('keeps what was typed in and the registration as waiting', function () {
    $registration = waitingRegistration($this->organization);

    expect($registration->status)->toBe(OrgUserRegistration::AWAITING_APPROVAL)
        ->and($registration->isAwaitingApproval())->toBeTrue()
        ->and($registration->details)->toBe(typedIn())
        ->and($registration->submitted_at)->not->toBeNull()
        ->and(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('gives the administrators the time the setting says to answer', function () {
    config(['registration.approval_days' => 5]);

    $registration = waitingRegistration($this->organization);

    expect($registration->expires_at->isBetween(now()->addDays(5)->subMinute(), now()->addDays(5)->addMinute()))->toBeTrue();
});

it('tells the administrators, with who it is and what they would get', function () {
    waitingRegistration($this->organization);

    Notification::assertSentTo($this->admin, OrgRegistrationNeedsApproval::class, fn (OrgRegistrationNeedsApproval $notice) => $notice->name === 'New Person'
        && $notice->email === 'new@example.com'
        && $notice->organizationName === $this->organization->name
        && $notice->apps === 'Files');
});

it('does not tell the administrators of another organization', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    $stranger = approvalAdmin($other, 'strangeradmin');

    waitingRegistration($this->organization);

    Notification::assertNotSentTo($stranger, OrgRegistrationNeedsApproval::class);
});

it('writes the request with the person, the apps and a link to where it is answered', function () {
    $notice = new OrgRegistrationNeedsApproval('Demo', 'New Person', 'new@example.com', 'Files, Mail');
    $mail = $notice->toMail($this->admin);

    expect($mail->subject)->toBe('New Person is waiting for your approval')
        ->and($mail->actionUrl)->toBe(url('/settings/registration'))
        ->and(collect($mail->introLines)->implode(' '))->toContain('new@example.com', 'Files, Mail')
        ->and($notice->toPanel()['title'])->toBe('New Person is waiting for your approval');
});

it('leaves the apps out of the request when there are none to name', function () {
    $notice = new OrgRegistrationNeedsApproval('Demo', 'New Person', 'new@example.com', '');

    expect(collect($notice->toMail($this->admin)->introLines)->implode(' '))->not->toContain('access to');
});

it('keeps the registration when the administrators cannot be told', function () {
    Notification::swap(new class extends Illuminate\Support\Testing\Fakes\NotificationFake
    {
        public function send($notifiables, $notification): void
        {
            throw new RuntimeException('mail is down');
        }
    });

    $registration = waitingRegistration($this->organization);

    expect($registration->isAwaitingApproval())->toBeTrue();
});

it('only submits a registration of its own organization that was not submitted', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    $theirs = OrgUserRegistration::generate($other, 'new@example.com');
    $submitted = waitingRegistration($this->organization, 'second@example.com');

    expect(fn () => $this->approvals->submit($theirs, typedIn()))->toThrow(LogicException::class)
        ->and(fn () => $this->approvals->submit($submitted, typedIn()))->toThrow(LogicException::class);
});

it('keeps the place of someone waiting when the same address asks for a link again', function () {
    $waiting = waitingRegistration($this->organization);

    OrgUserRegistration::generate($this->organization, 'new@example.com');

    expect(OrgUserRegistration::where('id', $waiting->id)->exists())->toBeTrue()
        ->and(OrgUserRegistration::where('email', 'new@example.com')->count())->toBe(2);
});

it('still replaces the earlier link when a link was not used', function () {
    OrgUserRegistration::generate($this->organization, 'new@example.com');
    OrgUserRegistration::generate($this->organization, 'new@example.com');

    expect(OrgUserRegistration::where('email', 'new@example.com')->count())->toBe(1);
});

it('lists the ones waiting for an organization, the oldest first, and not the ones that ran out', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    $first = waitingRegistration($this->organization, 'first@example.com');
    $first->forceFill(['submitted_at' => now()->subDay()])->save();
    $second = waitingRegistration($this->organization, 'second@example.com');
    $expired = waitingRegistration($this->organization, 'expired@example.com');
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();
    OrgUserRegistration::generate($this->organization, 'unsubmitted@example.com');
    $theirs = waitingRegistration($other, 'theirs@example.com');

    expect(OrgUserRegistration::awaitingApproval($this->organization)->pluck('id')->all())
        ->toBe([$first->id, $second->id])
        ->and(OrgUserRegistration::awaitingApproval($other)->pluck('id')->all())->toBe([$theirs->id]);
});

// -- Saying yes --------------------------------------------------------------------------------------

it('makes the account, welcomes them and uses up the registration when approved', function () {
    $registration = waitingRegistration($this->organization);

    $code = $this->approvals->approve($registration);

    $user = User::where('username', 'newperson')->firstOrFail();
    expect($user->email)->toBe('new@example.com')
        ->and($user->name)->toBe('New Person')
        ->and($user->organization_id)->toBe($this->organization->id)
        ->and($code)->toBeInstanceOf(NewUserCode::class)
        ->and($code->username)->toBe('newperson')
        ->and(OrgUserRegistration::count())->toBe(0);

    Notification::assertSentTo($user, OrgRegistrationComplete::class);
});

it('welcomes them in the language of the organization', function () {
    $this->organization->default_locale = 'es';
    $this->organization->save();

    $this->approvals->approve(waitingRegistration($this->organization));

    Notification::assertSentTo(User::where('username', 'newperson')->firstOrFail(), OrgRegistrationComplete::class, fn ($notice) => $notice->locale === 'es');
});

it('does not approve one that is not waiting', function () {
    $unsubmitted = OrgUserRegistration::generate($this->organization, 'new@example.com');

    expect(fn () => $this->approvals->approve($unsubmitted))->toThrow(RegistrationCannotBeApproved::class);
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('does not approve one that ran out', function () {
    $registration = waitingRegistration($this->organization);
    $registration->forceFill(['expires_at' => now()->subMinute()])->save();

    expect(fn () => $this->approvals->approve($registration))->toThrow(RegistrationCannotBeApproved::class);
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('does not approve one that was answered already', function () {
    $registration = waitingRegistration($this->organization);

    $this->approvals->approve($registration);

    // Another administrator pressing it a moment later is told so, and nothing is made twice
    expect(fn () => $this->approvals->approve($registration))->toThrow(RegistrationCannotBeApproved::class);
    expect(User::where('username', 'newperson')->count())->toBe(1);
});

it('does not approve another organization\'s registration', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    $theirs = waitingRegistration($other, 'theirs@example.com');

    expect(fn () => $this->approvals->approve($theirs))->toThrow(RegistrationCannotBeApproved::class);
});

it('does not approve past the plan maximum, and keeps the registration to turn down', function () {
    AppRole::query()->update(['access_type' => 'standard']);
    $this->app_instance->plan->updateSettings(['standard.max' => null]);
    $this->app_instance->plan->save();
    $this->organization->plan->updateSettings(['standard.max' => 1]);
    $this->organization->plan->save();
    User::where('username', 'demo')->update(['access_type' => 'standard']);
    $registration = waitingRegistration($this->organization);

    expect(fn () => $this->approvals->approve($registration))
        ->toThrow(RegistrationCannotBeApproved::class, __('messages.org_registration.full_admin'));

    expect(User::where('username', 'newperson')->exists())->toBeFalse()
        ->and(OrgUserRegistration::where('id', $registration->id)->exists())->toBeTrue();
});

it('does not approve a username that was taken while it waited', function () {
    $registration = waitingRegistration($this->organization);
    User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'newperson']);

    expect(fn () => $this->approvals->approve($registration))->toThrow(RegistrationCannotBeApproved::class, 'newperson');
    expect(OrgUserRegistration::where('id', $registration->id)->exists())->toBeTrue();
});

it('does not approve an address that got an account while it waited', function () {
    $registration = waitingRegistration($this->organization);
    User::factory()->create(['organization_id' => $this->organization->id, 'username' => 'someoneelse', 'email' => 'new@example.com']);

    expect(fn () => $this->approvals->approve($registration))->toThrow(RegistrationCannotBeApproved::class, 'new@example.com');
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

// -- Saying no ---------------------------------------------------------------------------------------

it('drops the registration and tells the person when turned down', function () {
    $registration = waitingRegistration($this->organization);

    $this->approvals->reject($registration);

    expect(OrgUserRegistration::count())->toBe(0)
        ->and(User::where('username', 'newperson')->exists())->toBeFalse();
    Notification::assertSentOnDemand(OrgRegistrationRejected::class, fn ($notice, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com'
        && $notice->organizationName === $this->organization->name);
});

it('writes the rejection with the organization named', function () {
    $mail = (new OrgRegistrationRejected('Demo'))->toMail(new Illuminate\Notifications\AnonymousNotifiable);

    expect($mail->subject)->toBe('Your registration with Demo')
        ->and(collect($mail->introLines)->implode(' '))->toContain('Demo');
});

it('does not turn down one that was answered already', function () {
    $registration = waitingRegistration($this->organization);
    $this->approvals->approve($registration);

    expect(fn () => $this->approvals->reject($registration))->toThrow(RegistrationCannotBeApproved::class);
    Notification::assertSentOnDemandTimes(OrgRegistrationRejected::class, 0);
});

it('still drops the registration when the person cannot be told', function () {
    $registration = waitingRegistration($this->organization);
    Notification::swap(new class extends Illuminate\Support\Testing\Fakes\NotificationFake
    {
        public function send($notifiables, $notification): void
        {
            throw new RuntimeException('mail is down');
        }
    });

    $this->approvals->reject($registration);

    expect(OrgUserRegistration::count())->toBe(0);
});
