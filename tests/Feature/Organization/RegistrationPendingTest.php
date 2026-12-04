<?php

// Phase 2 of docs/plans/self-registration.md, finding 15: the page that says the email was sent shows
// where it went, can send it again after a cooldown, and says how long the link lasts from the one
// number the link is made with; the emails build their links from the routes.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgRegistrationExists;
use App\Notifications\OrgRegistrationVerification;
use App\Organization;
use App\OrgUserRegistration;
use App\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TestSupports;

/** An app of the organization that hands out its registration link. */
function pendingTestApp(Organization $organization): void
{
    $application = Application::factory()->create();
    $role = AppRole::factory()->create(['application_id' => $application->id]);
    $version = AppVersion::factory()->create([
        'application_id' => $application->id,
        'roles' => ['order' => [$role->id], 'default_user_groups' => [$role->id]],
    ]);
    $plan = AppPlan::factory()->create(['application_id' => $application->id]);
    $plan->settings = array_merge($plan->settings, ['self_registration_enabled' => true]);
    $plan->save();

    AppInstance::factory()->create([
        'organization_id' => $organization->id,
        'application_id' => $application->id,
        'version_id' => $version->id,
        'plan_id' => $plan->id,
        'settings' => ['self_registration_enabled' => true],
    ]);
}

function pendingSessionKey(): string
{
    return 'org_register_email.demo';
}

function pendingCooldownKey(Organization $organization, string $email): string
{
    return 'org-register-cooldown:'.$organization->id.':'.sha1(strtolower($email));
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    pendingTestApp($this->organization);
    $this->base = '/public/org/demo/register';
    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
});

// -- The address it was sent to --------------------------------------------------------------------

it('remembers the address a link was asked for, for the page that follows', function () {
    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    expect(session(pendingSessionKey()))->toBe('new@example.com');
});

it('remembers an address that has an account in the same way, so the page says the same', function () {
    $this->post($this->base, ['email' => 'demo@example.com'])->assertSessionHasNoErrors();

    expect(session(pendingSessionKey()))->toBe('demo@example.com');
});

it('shows where the email was sent, and for how long the link works', function () {
    $this->withSession([pendingSessionKey() => 'new@example.com'])
        ->get($this->base.'/pending')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegisterPending')
            ->where('email', 'new@example.com')
            ->where('lifetime', '1 hour')
            ->where('cooldown', 0));
});

it('shows no address when nothing was asked for in this browser', function () {
    $this->get($this->base.'/pending')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('email', null)->where('cooldown', 0));
});

it('says how much of the cooldown is left', function () {
    RateLimiter::hit(pendingCooldownKey($this->organization, 'new@example.com'), 60);

    $this->withSession([pendingSessionKey() => 'new@example.com'])
        ->get($this->base.'/pending')
        ->assertInertia(fn ($page) => $page->where('cooldown', fn ($seconds) => $seconds > 0 && $seconds <= 60));
});

// -- Sending it again ------------------------------------------------------------------------------

it('sends the email again to the address that was asked about', function () {
    $this->withSession([pendingSessionKey() => 'new@example.com'])
        ->post($this->base.'/resend')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));

    Notification::assertSentOnDemand(
        OrgRegistrationVerification::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com',
    );
});

it('does not send it again before the cooldown is over', function () {
    $session = [pendingSessionKey() => 'new@example.com'];

    $this->withSession($session)->post($this->base.'/resend')->assertSessionHasNoErrors();
    $this->withSession($session)->post($this->base.'/resend')->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
});

it('starts the cooldown when the first email is sent', function () {
    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    $this->withSession([pendingSessionKey() => 'new@example.com'])
        ->post($this->base.'/resend')
        ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
});

it('sends it again once the cooldown is over, within the limit of three an hour', function () {
    $session = [pendingSessionKey() => 'new@example.com'];

    foreach (range(1, 4) as $i) {
        RateLimiter::clear(pendingCooldownKey($this->organization, 'new@example.com'));
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.4.{$i}"])
            ->withSession($session)
            ->post($this->base.'/resend')
            ->assertSessionHasNoErrors();
    }

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 3);
});

it('has nothing to send again when nothing was asked for in this browser', function () {
    $this->post($this->base.'/resend')->assertRedirect($this->base);

    Notification::assertNothingSent();
});

it('tells an address that has an account where to sign in, when it is sent again from the page', function () {
    $this->withSession([pendingSessionKey() => 'demo@example.com'])->post($this->base.'/resend')->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 0);
    Notification::assertSentOnDemandTimes(OrgRegistrationExists::class, 1);
});

// -- The lifetime of the link, from one number ------------------------------------------------------

it('makes the link last as long as the configuration says', function () {
    config(['registration.link_minutes' => 90]);

    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    expect($registration->expires_at->between(now()->addMinutes(89), now()->addMinutes(91)))->toBeTrue()
        ->and(OrgUserRegistration::lifetimeForHumans())->toBe('1 hour 30 minutes');
});

it('says the same lifetime in the email and on the page as the link has', function () {
    config(['registration.link_minutes' => 30]);

    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        OrgRegistrationVerification::class,
        function ($notification, $channels, $notifiable) {
            return str_contains(implode(' ', $notification->toMail($notifiable)->outroLines), '30 minutes');
        },
    );

    $this->withSession([pendingSessionKey() => 'new@example.com'])
        ->get($this->base.'/pending')
        ->assertInertia(fn ($page) => $page->where('lifetime', '30 minutes'));

    expect(OrgUserRegistration::where('email', 'new@example.com')->sole()->expires_at->between(now()->addMinutes(29), now()->addMinutes(31)))->toBeTrue();
});

it('says the lifetime in the language in use', function () {
    App::setLocale('es');

    expect(OrgUserRegistration::lifetimeForHumans())->toBe('1 hora');
});

// -- Links made from the routes -------------------------------------------------------------------

it('builds the link in the verification email from the route', function () {
    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        OrgRegistrationVerification::class,
        function ($notification, $channels, $notifiable) {
            $expected = route('public.org.register.verify', ['organization' => 'demo', 'token' => $notification->token]);

            return $notification->toMail($notifiable)->actionUrl === $expected;
        },
    );
});

it('builds the link in the welcome email from the route', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, [
        'username' => 'newperson',
        'first_name' => 'New',
        'last_name' => 'Person',
    ])->assertSessionHasNoErrors();

    $user = User::where('username', 'newperson')->firstOrFail();
    Notification::assertSentTo($user, OrgRegistrationComplete::class, function ($notification) use ($user) {
        $expected = route('public.password.set', ['code' => $notification->code]);

        return $notification->toMail($user)->actionUrl === $expected
            && $notification->toDatabase($user)['url'] === $expected;
    });
});
