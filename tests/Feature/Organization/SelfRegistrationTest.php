<?php

// The public self-registration flow (/public/org/{slug}/register): who can see it, the email step
// with its throttle and captcha, the verification link, and creating the user.
//
// Phase 0 of docs/plans/self-registration.md. The tests that are not skipped describe what the flow
// does today and must keep passing through the fixes. Each skipped test is a finding of that plan
// written as the behavior we want, with the finding's number in its skip reason: the phase that
// fixes it removes the skip.
//
// Not covered here: that the user lands in the default roles of the apps that opted in. The database
// account manager does not keep app roles (addToDefaultUserGroups does nothing), so that needs the
// LDAP suite.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Console\Calls\PruneOrgUserRegistrations;
use App\Events\Users\UserCreated as UserCreatedEvent;
use App\NewUserCode;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgRegistrationExists;
use App\Notifications\OrgRegistrationVerification;
use App\Organization;
use App\OrgUserRegistration;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Settings;
use App\SuborgUser;
use App\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TestSupports;

/**
 * An app instance the organization's registration link would hand out. Each switch can be turned off
 * to get one of the ways the link stays closed: the plan does not allow it, the administrator has not
 * turned it on, or the version has no default user roles.
 *
 * @param  array{plan?: bool, instance?: bool, roles?: bool}  $switches
 */
function selfRegistrationApp(Organization $organization, array $switches = []): AppInstance
{
    $switches = array_merge(['plan' => true, 'instance' => true, 'roles' => true], $switches);

    $application = Application::factory()->create();
    $role = AppRole::factory()->create(['application_id' => $application->id]);
    $version = AppVersion::factory()->create([
        'application_id' => $application->id,
        'roles' => ['order' => [$role->id], 'default_user_groups' => $switches['roles'] ? [$role->id] : []],
    ]);

    $plan = AppPlan::factory()->create(['application_id' => $application->id]);
    $plan->settings = array_merge($plan->settings, ['self_registration_enabled' => $switches['plan']]);
    $plan->save();

    return AppInstance::factory()->create([
        'organization_id' => $organization->id,
        'application_id' => $application->id,
        'version_id' => $version->id,
        'plan_id' => $plan->id,
        'settings' => ['self_registration_enabled' => $switches['instance']],
    ]);
}

function registrationDetails(array $overrides = []): array
{
    return array_merge([
        'username' => 'newperson',
        'first_name' => 'New',
        'last_name' => 'Person',
        'phone_number' => '555-0100',
    ], $overrides);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    $this->app_instance = selfRegistrationApp($this->organization);

    $this->base = '/public/org/demo/register';

    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
});

// -- Who can see the link ---------------------------------------------------------------------------

it('shows the first step when an app has registration on', function () {
    $this->get($this->base)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegister')
            ->where('organization.slug', 'demo')
            ->where('organization.name', 'Demo'));
});

dataset('closed_registration', [
    'the administrator has not turned it on' => [['instance' => false]],
    'the plan does not allow it' => [['plan' => false]],
    'the version has no default user roles' => [['roles' => false]],
]);

it('is closed on every step unless an app opts in', function (array $switches) {
    AppInstance::query()->delete();
    selfRegistrationApp($this->organization, $switches);
    $token = OrgUserRegistration::generate($this->organization, 'someone@example.com')->plainToken;

    // A link followed gets the page that says it is closed; a form sent goes back to it
    $this->get($this->base)->assertNotFound();
    $this->post($this->base, ['email' => 'someone@example.com'])->assertRedirect($this->base);
    $this->get($this->base.'/pending')->assertNotFound();
    $this->get($this->base.'/verify/'.$token)->assertNotFound();
    $this->post($this->base.'/verify/'.$token, registrationDetails())->assertRedirect($this->base);
    $this->post($this->base.'/verify/'.$token.'/renew')->assertRedirect($this->base);

    Notification::assertNothingSent();
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
})->with('closed_registration');

it('is closed for an organization with no apps', function () {
    AppInstance::query()->delete();

    $this->get($this->base)->assertNotFound();
});

it('is closed in single-organization mode', function () {
    useSingleTenancy();

    $this->get($this->base)->assertNotFound();
    $this->post($this->base, ['email' => 'someone@example.com'])->assertNotFound();
});

it('only counts the apps that opted in', function () {
    $second = selfRegistrationApp($this->organization, ['instance' => false]);
    $third = selfRegistrationApp($this->organization, ['plan' => false]);

    $apps = $this->organization->fresh()->selfRegistrationApps();

    expect($apps->pluck('id')->all())->toBe([$this->app_instance->id])
        ->and($apps->pluck('id')->all())->not->toContain($second->id, $third->id);
});

// -- Step 1: the email ------------------------------------------------------------------------------

it('sends a verification link to the address and stores a registration that lasts an hour', function () {
    $this->post($this->base, ['email' => 'new@example.com'])
        ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));

    Notification::assertSentOnDemand(
        OrgRegistrationVerification::class,
        function ($notification, $channels, $notifiable) {
            $url = $notification->toMail($notifiable)->actionUrl;

            return $notifiable->routes['mail'] === 'new@example.com'
                && str_ends_with($url, '/public/org/demo/register/verify/'.$notification->token);
        },
    );

    $registration = OrgUserRegistration::where('email', 'new@example.com')->sole();
    expect($registration->organization_id)->toBe($this->organization->id)
        ->and($registration->expires_at->between(now()->addMinutes(59), now()->addMinutes(61)))->toBeTrue();
});

it('shows the pending page', function () {
    $this->get($this->base.'/pending')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/OrgRegisterPending')->where('organization.slug', 'demo'));
});

it('replaces the earlier link when the same address asks again', function () {
    $first = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    $second = OrgUserRegistration::where('email', 'new@example.com')->sole();
    expect($second->plainToken)->not->toBe($first->plainToken)
        ->and(OrgUserRegistration::count())->toBe(1);
});

it('rejects a missing or malformed address without sending anything', function (?string $email) {
    $this->post($this->base, ['email' => $email])->assertSessionHasErrors('email');

    Notification::assertNothingSent();
    expect(OrgUserRegistration::count())->toBe(0);
})->with([
    'empty' => [''],
    'missing' => [null],
    'not an address' => ['not-an-email'],
]);

it('sends no verification link to an address that already has an account', function () {
    $this->post($this->base, ['email' => 'demo@example.com']);

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 0);
    expect(OrgUserRegistration::count())->toBe(0);
});

it('tells the owner of an address that already has an account, with where to sign in and reset', function () {
    $this->post($this->base, ['email' => 'demo@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        OrgRegistrationExists::class,
        function ($notification, $channels, $notifiable) {
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'demo@example.com'
                && $mail->actionUrl === route('login')
                && collect($mail->outroLines)->contains(fn ($line) => str_contains($line, route('password.request')));
        },
    );
    Notification::assertSentOnDemandTimes(OrgRegistrationExists::class, 1);
});

it('stops an address after five tries from the same IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post($this->base, ['email' => "person{$i}@example.com"])->assertSessionHasNoErrors();
    }

    $this->post($this->base, ['email' => 'person6@example.com'])->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Too many registration attempts');
    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 5);
});

// -- Step 1: the captcha ----------------------------------------------------------------------------

it('does not ask for a captcha when none is configured', function () {
    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
});

it('passes the captcha token to the provider with the secret and accepts a success', function (string $provider, string $url) {
    Settings::update('captcha_provider', $provider);
    Settings::update('captcha_secret_key', 'secret-key');
    Http::fake([$url => Http::response(['success' => true])]);

    $this->post($this->base, ['email' => 'new@example.com', 'captcha_token' => 'the-token'])
        ->assertSessionHasNoErrors();

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://'.parse_url($url, PHP_URL_HOST))
        && $request['secret'] === 'secret-key'
        && $request['response'] === 'the-token');
    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
})->with([
    'turnstile' => ['turnstile', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'],
    'hcaptcha' => ['hcaptcha', 'https://hcaptcha.com/siteverify'],
]);

it('refuses a registration when the captcha is missing or fails', function (?string $token, bool $provider_says_ok) {
    Settings::update('captcha_provider', 'turnstile');
    Settings::update('captcha_secret_key', 'secret-key');
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $provider_says_ok])]);

    $this->post($this->base, ['email' => 'new@example.com', 'captcha_token' => $token])
        ->assertSessionHasErrors(['email' => __('messages.org_registration.captcha_failed')]);

    Notification::assertNothingSent();
    expect(OrgUserRegistration::count())->toBe(0);
})->with([
    'no token' => [null, true],
    'the provider rejects the token' => ['bad-token', false],
]);

it('does not call the captcha provider when there is no token', function () {
    Settings::update('captcha_provider', 'turnstile');
    Http::fake();

    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasErrors('email');

    Http::assertNothingSent();
});

// -- Step 2: the verification link ------------------------------------------------------------------

it('opens the details form for a valid link and shows the address it was sent to', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->get($this->base.'/verify/'.$registration->plainToken)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegisterComplete')
            ->where('email', 'new@example.com')
            ->where('token', $registration->plainToken));
});

it('sends a link we know nothing about back to the first step with an error', function () {
    $token = 'not-a-real-token';

    $this->get($this->base.'/verify/'.$token)
        ->assertRedirect($this->base)
        ->assertSessionHasErrors(['email' => __('messages.org_registration.token_invalid')]);

    $this->post($this->base.'/verify/'.$token, registrationDetails())
        ->assertRedirect($this->base)
        ->assertSessionHasErrors('email');

    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('does not accept another organization\'s link', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    $registration = OrgUserRegistration::generate($other, 'new@example.com');

    $this->get($this->base.'/verify/'.$registration->plainToken)->assertRedirect($this->base);
});

it('does not use up the link by opening it', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->get($this->base.'/verify/'.$registration->plainToken)->assertOk();
    $this->get($this->base.'/verify/'.$registration->plainToken)->assertOk();

    expect(OrgUserRegistration::count())->toBe(1);
});

// -- Step 2: creating the user ----------------------------------------------------------------------

it('creates the user with the verified address and sends them to set a password', function () {
    Event::fake([UserCreatedEvent::class]);
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $response = $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails());

    $user = User::where('username', 'newperson')->firstOrFail();
    $code = NewUserCode::where('username', 'newperson')->firstOrFail();

    expect($user->email)->toBe('new@example.com')
        ->and($user->first_name)->toBe('New')
        ->and($user->last_name)->toBe('Person')
        ->and($user->name)->toBe('New Person')
        ->and($user->organization_id)->toBe($this->organization->id)
        ->and($code->organization_id)->toBe($this->organization->id)
        ->and($code->activated)->toBeFalsy();

    $response->assertSessionHasNoErrors()->assertRedirect(route('public.password.set', ['code' => $code->code]));

    Notification::assertSentTo($user, OrgRegistrationComplete::class);
    Event::assertDispatched(UserCreatedEvent::class);
});

it('uses up the link once the account exists', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $url = $this->base.'/verify/'.$registration->plainToken;

    $this->post($url, registrationDetails());
    expect(OrgUserRegistration::count())->toBe(0);

    $this->post($url, registrationDetails(['username' => 'another']))
        ->assertRedirect($this->base)
        ->assertSessionHasErrors('email');

    expect(User::where('email', 'new@example.com')->count())->toBe(1)
        ->and(User::where('username', 'another')->exists())->toBeFalse();
});

it('records a user of a suborganization against that suborganization', function () {
    // A suborganization is made with its parent's plan, which the user limit is read from
    $sub = Organization::factory()->create([
        'slug' => 'subco',
        'parent_organization_id' => $this->organization->id,
        'plan_id' => $this->organization->plan_id,
    ]);
    selfRegistrationApp($sub);
    $registration = OrgUserRegistration::generate($sub, 'sub@example.com');

    $this->post('/public/org/subco/register/verify/'.$registration->plainToken, registrationDetails(['username' => 'subuser']))
        ->assertSessionHasNoErrors();

    expect(SuborgUser::where('username', 'subuser')->sole()->organization_id)->toBe($sub->id);
});

it('does not record a top-level organization\'s user as a suborganization user', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails())->assertSessionHasNoErrors();

    expect(SuborgUser::count())->toBe(0);
});

it('validates the details and keeps the link usable', function (array $details, string|array $errors) {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, $details)->assertSessionHasErrors($errors);

    expect(User::where('email', 'new@example.com')->exists())->toBeFalse()
        ->and(OrgUserRegistration::count())->toBe(1);
})->with([
    'nothing' => [[], ['username', 'first_name', 'last_name']],
    'no username' => [registrationDetails(['username' => '']), 'username'],
    'upper case username' => [registrationDetails(['username' => 'NewPerson']), 'username'],
    'username with a dot' => [registrationDetails(['username' => 'new.person']), 'username'],
    'username that is too long' => [registrationDetails(['username' => str_repeat('a', 101)]), 'username'],
    'a username that is taken' => [registrationDetails(['username' => 'demo']), 'username'],
    'no first name' => [registrationDetails(['first_name' => '']), 'first_name'],
    'no last name' => [registrationDetails(['last_name' => '']), 'last_name'],
    'a phone number that is too long' => [registrationDetails(['phone_number' => str_repeat('1', 31)]), 'phone_number'],
]);

it('does not need a phone number', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails(['phone_number' => null]))
        ->assertSessionHasNoErrors();

    expect(User::where('username', 'newperson')->exists())->toBeTrue();
});

it('takes the address from the link and not from the form', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails(['email' => 'someone-else@example.com']));

    expect(User::where('username', 'newperson')->sole()->email)->toBe('new@example.com');
});

// -- The registration record ------------------------------------------------------------------------

it('stores only a hash of the token, not the token that is in the link', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    expect($registration->plainToken)->toHaveLength(64)
        ->and(OrgUserRegistration::where('token', $registration->plainToken)->exists())->toBeFalse()
        ->and(OrgUserRegistration::whereKey($registration->id)->value('token'))->toBe(hash('sha256', $registration->plainToken));
});

it('finds a registration by the token in its link, within its own organization', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $other = Organization::factory()->create(['slug' => 'other']);

    expect(OrgUserRegistration::findByToken($this->organization, $registration->plainToken)?->id)->toBe($registration->id)
        ->and(OrgUserRegistration::findByToken($this->organization, 'not-the-token'))->toBeNull()
        ->and(OrgUserRegistration::findByToken($other, $registration->plainToken))->toBeNull();
});

it('does not take the stored hash as a link', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $stored = OrgUserRegistration::whereKey($registration->id)->value('token');

    $this->get($this->base.'/verify/'.$stored)->assertRedirect($this->base);
    $this->post($this->base.'/verify/'.$stored, registrationDetails())->assertRedirect($this->base);

    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('puts a token in the email that opens the registration it was made for', function () {
    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(OrgRegistrationVerification::class, function ($notification) {
        return OrgUserRegistration::findByToken($this->organization, $notification->token)?->email === 'new@example.com';
    });
});

it('carries the token as plain text, as a queued notification is rebuilt without anything not stored', function () {
    $notification = new OrgRegistrationVerification($this->organization, 'the-token');

    expect(unserialize(serialize($notification))->token)->toBe('the-token');
});

it('hashes the tokens that are stored already, so that the links already sent keep working', function () {
    $migration = require base_path('database/migrations/2026_12_01_000000_hash_org_user_registration_tokens.php');
    DB::table('org_user_registrations')->insert([
        'organization_id' => $this->organization->id,
        'email' => 'before@example.com',
        'token' => str_repeat('a', 64),
        'expires_at' => now()->addHour(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration->up();

    expect(OrgUserRegistration::where('token', str_repeat('a', 64))->exists())->toBeFalse()
        ->and(OrgUserRegistration::findByToken($this->organization, str_repeat('a', 64))?->email)->toBe('before@example.com');
});

it('knows when a registration has expired', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    expect($registration->isExpired())->toBeFalse();

    $registration->expires_at = now()->subSecond();
    expect($registration->isExpired())->toBeTrue();
});

it('keeps one registration per address and organization', function () {
    $first = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $second = OrgUserRegistration::generate($this->organization, 'new@example.com');
    OrgUserRegistration::generate($this->organization, 'other@example.com');

    expect(OrgUserRegistration::count())->toBe(2)
        ->and(OrgUserRegistration::where('id', $first->id)->exists())->toBeFalse()
        ->and(OrgUserRegistration::where('id', $second->id)->exists())->toBeTrue()
        ->and(strlen($second->plainToken))->toBe(64);
});

// -- The set-password link ---------------------------------------------------------------------------

it('gives the set-password link the same 72 hours as an invited user', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails());

    $expires = NewUserCode::where('username', 'newperson')->firstOrFail()->expires_at;
    expect(NewUserCode::LIFETIME_HOURS)->toBe(72)
        ->and($expires)->not->toBeNull()
        ->and($expires->between(now()->addHours(71), now()->addHours(73)))->toBeTrue();
});

function expiredPasswordCode(Organization $organization, ?DateTimeInterface $expires_at): NewUserCode
{
    $code = new NewUserCode;
    $code->organization()->associate($organization);
    $code->generate('newperson');
    $code->status = 'sent';
    $code->expires_at = $expires_at;
    $code->save();

    return $code;
}

it('says so, and points to the password reset, when the set-password link has expired', function () {
    $code = expiredPasswordCode($this->organization, now()->subMinute());

    $this->get('/public/setpassword/'.$code->code)
        ->assertStatus(410)
        ->assertInertia(fn ($page) => $page
            ->component('Auth/SetPasswordExpired')
            ->where('resetUrl', route('password.request')));
});

it('does not set a password with an expired link, and sends the person to the page that explains it', function () {
    $code = expiredPasswordCode($this->organization, now()->subMinute());

    $this->post('/public/setpassword/'.$code->code.'/save', [
        'password' => 'Str0ng!Passw0rd#2026',
        'password_confirmation' => 'Str0ng!Passw0rd#2026',
    ])->assertRedirect(route('public.password.set', ['code' => $code->code]));

    expect($code->fresh()->activated)->toBeFalsy();
});

it('still opens a set-password link that has no expiry, as the ones sent before this was added', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails());
    NewUserCode::where('username', 'newperson')->update(['expires_at' => null]);
    $code = NewUserCode::where('username', 'newperson')->firstOrFail()->code;

    $this->get('/public/setpassword/'.$code)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/SetPassword')->where('user.email', 'new@example.com'));
});

// -- Findings of docs/plans/self-registration.md, as the behavior we want ---------------------------

function cspDirective(?string $policy, string $directive): string
{
    preg_match('/(?:^|; )'.preg_quote($directive, '/').' ([^;]*)/', (string) $policy, $matches);

    return $matches[1] ?? '';
}

it('lets the captcha provider load its widget on the registration pages', function (string $provider, array $hosts) {
    Settings::update('captcha_provider', $provider);

    foreach ([$this->base, $this->base.'/pending'] as $url) {
        $policy = $this->get($url)->headers->get('Content-Security-Policy');

        foreach (['script-src', 'frame-src', 'connect-src'] as $directive) {
            foreach ($hosts as $host) {
                expect(cspDirective($policy, $directive))->toContain($host);
            }
        }
    }
})->with([
    'turnstile' => ['turnstile', ['https://challenges.cloudflare.com']],
    'hcaptcha' => ['hcaptcha', ['https://hcaptcha.com', 'https://*.hcaptcha.com']],
]);

it('keeps the policy as it was when no captcha is set', function () {
    $policy = $this->get($this->base)->headers->get('Content-Security-Policy');

    expect($policy)->not->toContain('cloudflare')->not->toContain('hcaptcha')
        ->and(cspDirective($policy, 'frame-src'))->toBe("'self' https://js.stripe.com https://hooks.stripe.com");
});

it('only opens the policy to the captcha provider on the registration pages', function () {
    Settings::update('captcha_provider', 'turnstile');

    $policy = $this->get('/login')->headers->get('Content-Security-Policy');

    expect($policy)->not->toContain('challenges.cloudflare.com');
});

// -- Findings of docs/plans/self-registration.md, as the behavior we want ---------------------------

it('does not add users past the plan maximum', function () {
    // The default role gives a standard seat: a smaller one would not be held back by this
    AppRole::query()->update(['access_type' => 'standard']);
    // Where the organization pays for each app, the app's own cap counts and the organization's is only
    // the fallback for an app with none: the factory gives the app a cap of its own, with room in it
    $this->app_instance->plan->updateSettings(['standard.max' => null]);
    $this->app_instance->plan->save();
    $this->organization->plan->updateSettings(['standard.max' => 1]);
    $this->organization->plan->save();
    User::where('username', 'demo')->update(['access_type' => 'standard']);
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails())
        ->assertSessionHasErrors(['limit' => __('messages.org_registration.full')]);

    expect(User::where('username', 'newperson')->exists())->toBeFalse()
        ->and(OrgUserRegistration::where('id', $registration->id)->exists())->toBeTrue();
});

it('does not add users to a deactivated organization', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $this->organization->status = 'deactivated';
    $this->organization->save();

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails())->assertRedirect($this->base);

    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('answers the same for an address that has an account and one that does not', function () {
    $known = $this->post($this->base, ['email' => 'demo@example.com']);
    $unknown = $this->post($this->base, ['email' => 'nobody@example.com']);

    $known->assertSessionHasNoErrors();
    $unknown->assertSessionHasNoErrors();
    expect($known->getStatusCode())->toBe($unknown->getStatusCode())
        ->and($known->headers->get('Location'))->toBe($unknown->headers->get('Location'))
        ->and($known->headers->get('Location'))->toBe(route('public.org.register.pending', ['organization' => 'demo']));

    // What differs is the email, which only the owner of the address sees
    Notification::assertSentOnDemandTimes(OrgRegistrationExists::class, 1);
    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
});

it('limits how many verification emails one address receives, whatever the IP', function () {
    foreach (range(1, 6) as $i) {
        $response = $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->post($this->base, ['email' => 'victim@example.com']);

        // Over the limit it answers like any other time, so it shows nothing about the address
        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));
    }

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 3);
});

it('limits an address that has an account in the same way, and answers the same', function () {
    foreach (range(1, 5) as $i) {
        $response = $this->withServerVariables(['REMOTE_ADDR' => "10.0.1.{$i}"])
            ->post($this->base, ['email' => 'demo@example.com']);
        $response->assertSessionHasNoErrors();
    }

    Notification::assertSentOnDemandTimes(OrgRegistrationExists::class, 3);
});

it('counts an address once whatever its case', function () {
    foreach (['Victim@Example.com', 'victim@example.com', 'VICTIM@EXAMPLE.COM', 'victim@EXAMPLE.com'] as $i => $email) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.2.{$i}"])->post($this->base, ['email' => $email]);
    }

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 3);
});

it('does not count a mistyped address against the limit', function () {
    foreach (range(1, 5) as $i) {
        $this->post($this->base, ['email' => 'not-an-email']);
    }

    $this->post($this->base, ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
});

it('does not count a failed captcha against the limit either', function () {
    Settings::update('captcha_provider', 'turnstile');
    Settings::update('captcha_secret_key', 'secret-key');
    // The provider accepts one token only
    Http::fake(['challenges.cloudflare.com/*' => fn ($request) => Http::response(['success' => $request['response'] === 'good'])]);

    foreach (range(1, 5) as $i) {
        $this->post($this->base, ['email' => 'new@example.com', 'captcha_token' => 'bad'])->assertSessionHasErrors('email');
    }

    $this->post($this->base, ['email' => 'new@example.com', 'captcha_token' => 'good'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 1);
});

// -- Making the account is all or nothing ------------------------------------------------------------

it('leaves nothing behind and keeps the link when creating the account fails', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    Event::listen(UserCreatedEvent::class, fn () => throw new RuntimeException('directory is down'));

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails())
        ->assertSessionHasErrors(['registration' => __('messages.org_registration.failed')]);

    // Not even a deleted user: the database account manager keeps those, with the name still taken
    expect(User::withTrashed()->where('username', 'newperson')->exists())->toBeFalse()
        ->and(NewUserCode::where('username', 'newperson')->exists())->toBeFalse()
        ->and(OrgUserRegistration::where('id', $registration->id)->exists())->toBeTrue();

    // The email that tells them about the account is the last step, so it was never sent
    Notification::assertNothingSent();
});

it('lets the person try again with the same details after it fails', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    $url = $this->base.'/verify/'.$registration->plainToken;
    $calls = 0;
    Event::listen(UserCreatedEvent::class, function () use (&$calls) {
        if (++$calls === 1) {
            throw new RuntimeException('directory is down');
        }
    });

    $this->post($url, registrationDetails())->assertSessionHasErrors('registration');
    $this->post($url, registrationDetails())->assertSessionHasNoErrors();

    $user = User::where('username', 'newperson')->sole();
    expect(User::where('email', 'new@example.com')->count())->toBe(1)
        ->and(NewUserCode::where('username', 'newperson')->count())->toBe(1)
        ->and(OrgUserRegistration::where('id', $registration->id)->exists())->toBeFalse();
    Notification::assertSentToTimes($user, OrgRegistrationComplete::class, 1);
});

it('removes the record of a suborganization user when creating the account fails', function () {
    $sub = Organization::factory()->create([
        'slug' => 'subco',
        'parent_organization_id' => $this->organization->id,
        'plan_id' => $this->organization->plan_id,
    ]);
    selfRegistrationApp($sub);
    $registration = OrgUserRegistration::generate($sub, 'sub@example.com');
    Event::listen(UserCreatedEvent::class, fn () => throw new RuntimeException('directory is down'));

    $this->post('/public/org/subco/register/verify/'.$registration->plainToken, registrationDetails(['username' => 'subuser']))
        ->assertSessionHasErrors('registration');

    expect(SuborgUser::where('username', 'subuser')->exists())->toBeFalse()
        ->and(User::withTrashed()->where('username', 'subuser')->exists())->toBeFalse();
});

it('does not make a second account for an address that got one while the link was waiting', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');
    AccountManager::users($this->organization)->add([
        'username' => 'someoneelse',
        'first_name' => 'Someone',
        'last_name' => 'Else',
        'email' => 'new@example.com',
        'password' => 'password',
    ]);

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails())
        ->assertRedirect($this->base)
        ->assertSessionHasErrors(['email' => __('messages.rule.email_address_exists')]);

    expect(User::where('email', 'new@example.com')->count())->toBe(1)
        ->and(User::where('username', 'newperson')->exists())->toBeFalse()
        ->and(OrgUserRegistration::where('id', $registration->id)->exists())->toBeFalse();
});

// -- A link that ran out ------------------------------------------------------------------------------

/** A registration whose link ran out a minute ago, as one that was just opened late. */
function expiredRegistration(Organization $organization, string $email = 'new@example.com'): OrgUserRegistration
{
    $registration = OrgUserRegistration::generate($organization, $email);
    OrgUserRegistration::whereKey($registration->id)->update(['expires_at' => now()->subMinute()]);

    return $registration;
}

it('says so when the link ran out, and offers a new one to the same address', function () {
    $registration = expiredRegistration($this->organization);

    $this->get($this->base.'/verify/'.$registration->plainToken)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegisterExpired')
            ->where('organization.slug', 'demo')
            ->where('token', $registration->plainToken)
            // Enough to know it, not to learn it
            ->where('email', 'n***@example.com'));
});

it('sends someone whose link ran out while they filled the form in to the page that says so', function () {
    $registration = expiredRegistration($this->organization);

    $this->post($this->base.'/verify/'.$registration->plainToken, registrationDetails())
        ->assertRedirect(route('public.org.register.verify', ['organization' => 'demo', 'token' => $registration->plainToken]));

    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

it('sends a new link to the address the old one was for', function () {
    $expired = expiredRegistration($this->organization);

    $this->post($this->base.'/verify/'.$expired->plainToken.'/renew')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));

    $new_token = null;
    Notification::assertSentOnDemand(OrgRegistrationVerification::class, function ($notification, $channels, $notifiable) use (&$new_token) {
        $new_token = $notification->token;

        return $notifiable->routes['mail'] === 'new@example.com';
    });

    // The new link opens the form; the old one is gone, replaced by it
    expect($new_token)->not->toBe($expired->plainToken)
        ->and(OrgUserRegistration::where('email', 'new@example.com')->count())->toBe(1)
        ->and(OrgUserRegistration::findByToken($this->organization, $expired->plainToken))->toBeNull();

    $this->get($this->base.'/verify/'.$new_token)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/OrgRegisterComplete')->where('email', 'new@example.com'));
});

it('tells the owner of an address that got an account meanwhile, in place of a new link', function () {
    $expired = expiredRegistration($this->organization);
    AccountManager::users($this->organization)->add([
        'username' => 'someoneelse',
        'first_name' => 'Someone',
        'last_name' => 'Else',
        'email' => 'new@example.com',
        'password' => 'password',
    ]);

    $this->post($this->base.'/verify/'.$expired->plainToken.'/renew')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));

    Notification::assertSentOnDemandTimes(OrgRegistrationExists::class, 1);
    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 0);
});

it('does not renew a link that is still good', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post($this->base.'/verify/'.$registration->plainToken.'/renew')
        ->assertRedirect(route('public.org.register.verify', ['organization' => 'demo', 'token' => $registration->plainToken]));

    Notification::assertNothingSent();
});

it('does not renew a link we know nothing about', function () {
    $this->post($this->base.'/verify/not-a-real-token/renew')
        ->assertRedirect($this->base)
        ->assertSessionHasErrors(['email' => __('messages.org_registration.token_invalid')]);

    Notification::assertNothingSent();
});

it('limits renewing in the same way as asking for a link', function () {
    // Three emails an hour to one address, and the fourth asked for gets the usual answer and nothing
    foreach (range(1, 4) as $i) {
        $registration = expiredRegistration($this->organization);

        $this->withServerVariables(['REMOTE_ADDR' => "10.0.3.{$i}"])
            ->post($this->base.'/verify/'.$registration->plainToken.'/renew')
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('public.org.register.pending', ['organization' => 'demo']));
    }

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 3);
});

it('counts renewing against the attempts from one IP address', function () {
    foreach (range(1, 5) as $i) {
        $registration = expiredRegistration($this->organization, "person{$i}@example.com");
        $this->post($this->base.'/verify/'.$registration->plainToken.'/renew')->assertSessionHasNoErrors();
    }

    $registration = expiredRegistration($this->organization, 'person6@example.com');
    $this->post($this->base.'/verify/'.$registration->plainToken.'/renew')->assertSessionHasErrors('email');

    Notification::assertSentOnDemandTimes(OrgRegistrationVerification::class, 5);
});

it('does not send a new link to a full organization', function () {
    AppRole::query()->update(['access_type' => 'standard']);
    $this->app_instance->plan->updateSettings(['standard.max' => null]);
    $this->app_instance->plan->save();
    $this->organization->plan->updateSettings(['standard.max' => 1]);
    $this->organization->plan->save();
    User::where('username', 'demo')->update(['access_type' => 'standard']);
    $registration = expiredRegistration($this->organization);

    $this->post($this->base.'/verify/'.$registration->plainToken.'/renew')
        ->assertSessionHasErrors(['email' => __('messages.org_registration.full')]);

    Notification::assertNothingSent();
});

// Finding 7: registrations whose link ran out are removed, after a while.
it('removes registrations that ran out more than a day ago and keeps the rest', function () {
    $old = OrgUserRegistration::generate($this->organization, 'old@example.com');
    $recent = OrgUserRegistration::generate($this->organization, 'recent@example.com');
    OrgUserRegistration::generate($this->organization, 'open@example.com');
    OrgUserRegistration::whereKey($old->id)->update(['expires_at' => now()->subHours(25)]);
    OrgUserRegistration::whereKey($recent->id)->update(['expires_at' => now()->subHours(23)]);

    (new PruneOrgUserRegistrations)();

    // One that ran out an hour ago is kept, so that its link can still be recognized and renewed
    expect(OrgUserRegistration::pluck('email')->all())->toEqualCanonicalizing(['recent@example.com', 'open@example.com']);
});

it('keeps expired registrations as long as the configuration says', function () {
    config(['registration.prune_after_hours' => 1]);
    $gone = OrgUserRegistration::generate($this->organization, 'gone@example.com');
    $kept = OrgUserRegistration::generate($this->organization, 'kept@example.com');
    OrgUserRegistration::whereKey($gone->id)->update(['expires_at' => now()->subHours(2)]);
    OrgUserRegistration::whereKey($kept->id)->update(['expires_at' => now()->subMinutes(30)]);

    (new PruneOrgUserRegistrations)();

    expect(OrgUserRegistration::pluck('email')->all())->toBe(['kept@example.com']);
});

it('prunes every organization, and says how many it removed', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    foreach ([$this->organization, $other] as $organization) {
        $registration = OrgUserRegistration::generate($organization, 'old@example.com');
        OrgUserRegistration::whereKey($registration->id)->update(['expires_at' => now()->subDays(2)]);
    }

    expect(OrgUserRegistration::pruneExpired(24))->toBe(2)
        ->and(OrgUserRegistration::count())->toBe(0);
});

it('is scheduled once a day', function () {
    Artisan::call('schedule:list');

    $line = collect(explode("\n", Artisan::output()))->first(fn ($line) => str_contains($line, 'prune-org-user-registrations'));

    // The list pads the columns of the cron expression to line them up, so it is 30 4 * * * with spaces between
    expect($line)->not->toBeNull()->and($line)->toMatch('/\b30\s+4\s+\*\s+\*\s+\*/');
});
