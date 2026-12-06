<?php

// Phase 3 of docs/plans/self-registration.md: an organization can ask to be told when someone makes an
// account for themselves through the registration link (`registration.notify_admins`).

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgUserSelfRegistered;
use App\Organization;
use App\OrgUserRegistration;
use App\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Spatie\Permission\Models\Role;
use Tests\Support\TestSupports;

function adminNoticeApp(Organization $organization): AppInstance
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

function adminNoticeAdmin(Organization $organization, string $username): User
{
    $admin = User::factory()->create(['organization_id' => $organization->id, 'username' => $username]);
    Role::findOrCreate('organization_admin');
    $admin->assignRole('organization_admin');

    return $admin;
}

/** Registers someone through the link, as the person would after opening it */
function registerThroughLink(Organization $organization, string $username = 'newperson'): void
{
    $registration = OrgUserRegistration::generate($organization, $username.'@example.com');

    test()->post('/public/org/'.$organization->slug.'/register/verify/'.$registration->plainToken, [
        'username' => $username,
        'first_name' => 'New',
        'last_name' => 'Person',
        'phone_number' => '555-0100',
    ]);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    adminNoticeApp($this->organization);
    $this->admin = adminNoticeAdmin($this->organization, 'theadmin');

    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
});

it('tells nobody when the organization has not asked to be told', function () {
    registerThroughLink($this->organization);

    expect(User::where('username', 'newperson')->exists())->toBeTrue();
    Notification::assertNotSentTo($this->admin, OrgUserSelfRegistered::class);
});

it('tells the administrators who registered and what they can use, when asked to', function () {
    $this->organization->updateSetting('registration.notify_admins', true);
    $this->organization->save();

    registerThroughLink($this->organization);

    Notification::assertSentTo($this->admin, OrgUserSelfRegistered::class, function (OrgUserSelfRegistered $notification) {
        return $notification->username === 'newperson'
            && $notification->name === 'New Person'
            && $notification->email === 'newperson@example.com'
            && $notification->organizationName === $this->organization->name;
    });
});

it('writes the notice with the person, the username and a link to the user', function () {
    $notice = new OrgUserSelfRegistered('Demo', 'newperson', 'New Person', 'newperson@example.com', 'Files, Mail');

    $mail = $notice->toMail($this->admin);

    expect($mail->subject)->toBe('New Person registered with your organization')
        ->and($mail->actionUrl)->toBe(url('/users/newperson'))
        ->and(collect($mail->introLines)->implode(' '))->toContain('newperson@example.com', 'Files, Mail');
    expect($notice->toPanel()['title'])->toBe('New Person registered with your organization');
});

it('leaves the apps out of the notice when there are none to name', function () {
    $notice = new OrgUserSelfRegistered('Demo', 'newperson', 'New Person', 'newperson@example.com', '');

    expect(collect($notice->toMail($this->admin)->introLines)->implode(' '))->not->toContain('Files');
});

it('is delivered by mail and in the panel', function () {
    $notice = new OrgUserSelfRegistered('Demo', 'newperson', 'New Person', 'newperson@example.com', '');

    expect($notice->via($this->admin))->toBe([\App\Channels\PanelChannel::class, 'mail']);
});

it('does not tell the administrators of another organization', function () {
    $this->organization->updateSetting('registration.notify_admins', true);
    $this->organization->save();
    $other = Organization::factory()->create(['slug' => 'other']);
    $strangerAdmin = adminNoticeAdmin($other, 'strangeradmin');

    registerThroughLink($this->organization);

    Notification::assertNotSentTo($strangerAdmin, OrgUserSelfRegistered::class);
});

it('still welcomes the person, and does not tell them what only administrators are told', function () {
    $this->organization->updateSetting('registration.notify_admins', true);
    $this->organization->save();

    registerThroughLink($this->organization);

    $user = User::where('username', 'newperson')->firstOrFail();
    Notification::assertSentTo($user, OrgRegistrationComplete::class);
    Notification::assertNotSentTo($user, OrgUserSelfRegistered::class);
});

it('keeps the account when the administrators cannot be told', function () {
    $this->organization->updateSetting('registration.notify_admins', true);
    $this->organization->save();

    // Anything else is sent, as the welcome email is, and only the notice to administrators fails
    Notification::swap(new class extends NotificationFake
    {
        public function send($notifiables, $notification): void
        {
            if ($notification instanceof OrgUserSelfRegistered) {
                throw new RuntimeException('mail is down');
            }

            parent::send($notifiables, $notification);
        }
    });

    $registration = OrgUserRegistration::generate($this->organization, 'newperson@example.com');
    $response = $this->post('/public/org/demo/register/verify/'.$registration->plainToken, [
        'username' => 'newperson',
        'first_name' => 'New',
        'last_name' => 'Person',
    ]);

    $response->assertSessionHasNoErrors();
    expect(User::where('username', 'newperson')->exists())->toBeTrue()
        ->and(OrgUserRegistration::count())->toBe(0);
});

it('does not tell the administrators about a registration that failed', function () {
    $this->organization->updateSetting('registration.notify_admins', true);
    $this->organization->save();

    // A username that is already taken fails validation before anything is made
    adminNoticeAdmin($this->organization, 'newperson');
    registerThroughLink($this->organization);

    Notification::assertNotSentTo($this->admin, OrgUserSelfRegistered::class);
});
