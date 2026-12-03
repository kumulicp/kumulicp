<?php

// Phase 2 of docs/plans/self-registration.md, finding 9: someone who is not signed in has no language
// of their own, so an organization's registration pages and the emails they lead to are in the
// organization's, as the people it adds are (they get it when their account is made).

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\NewUserCode;
use App\Notifications\OrgRegistrationComplete;
use App\Notifications\OrgRegistrationExists;
use App\Notifications\OrgRegistrationVerification;
use App\Organization;
use App\OrgUserRegistration;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Settings;
use App\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TestSupports;

/** An app that hands out the organization's registration link. */
function languageTestApp(Organization $organization): void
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

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    $this->organization->default_locale = 'es';
    $this->organization->save();
    languageTestApp($this->organization);

    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
    App::setLocale('en');
});

it('shows the registration page in the language of the organization', function () {
    $this->get('/public/org/demo/register')->assertOk();

    expect(app()->getLocale())->toBe('es');
});

it('shows every step of registering in the language of the organization', function (string $method, string $path) {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->{$method}(str_replace('{token}', $registration->plainToken, $path));

    expect(app()->getLocale())->toBe('es');
})->with([
    'the pending page' => ['get', '/public/org/demo/register/pending'],
    'the details page' => ['get', '/public/org/demo/register/verify/{token}'],
    'sending the details' => ['post', '/public/org/demo/register/verify/{token}'],
    'asking for a link' => ['post', '/public/org/demo/register'],
]);

it('uses the language of the control panel when the organization has not chosen one', function () {
    $this->organization->default_locale = null;
    $this->organization->save();
    Settings::update('default_locale', 'es');

    $this->get('/public/org/demo/register')->assertOk();
    expect(app()->getLocale())->toBe('es');

    App::setLocale('en');
    Settings::update('default_locale', null);
    config(['app.locale' => 'en']);

    $this->get('/public/org/demo/register')->assertOk();
    expect(app()->getLocale())->toBe('en');
});

it('keeps the language of someone who is signed in', function () {
    $user = User::where('username', 'demo')->firstOrFail();
    $user->locale = 'en';
    $user->save();

    $this->actingAs($user)->get('/public/org/demo/register')->assertOk();

    expect(app()->getLocale())->toBe('en');
});

it('does not give the organization\'s language to the pages that are not its own', function () {
    $this->get('/login')->assertOk();

    expect(app()->getLocale())->toBe('en');
});

it('sends the email with the link in the language of the organization', function () {
    $this->post('/public/org/demo/register', ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(OrgRegistrationVerification::class, fn ($notification) => $notification->locale === 'es');
});

it('sends the email to someone who already has an account in the language of the organization', function () {
    $this->post('/public/org/demo/register', ['email' => 'demo@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(OrgRegistrationExists::class, fn ($notification) => $notification->locale === 'es');
});

it('sends the welcome email in the language of the organization', function () {
    $registration = OrgUserRegistration::generate($this->organization, 'new@example.com');

    $this->post('/public/org/demo/register/verify/'.$registration->plainToken, [
        'username' => 'newperson',
        'first_name' => 'New',
        'last_name' => 'Person',
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo(
        User::where('username', 'newperson')->firstOrFail(),
        OrgRegistrationComplete::class,
        fn ($notification) => $notification->locale === 'es',
    );
});

it('falls back to the control panel for the emails too', function () {
    $this->organization->default_locale = null;
    $this->organization->save();
    config(['app.locale' => 'en']);

    $this->post('/public/org/demo/register', ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(OrgRegistrationVerification::class, fn ($notification) => $notification->locale === 'en');
});

it('shows the page where a new person sets a password in the language of their organization', function () {
    AccountManager::users($this->organization)->add([
        'username' => 'newperson',
        'first_name' => 'New',
        'last_name' => 'Person',
        'email' => 'new@example.com',
        'password' => 'password',
    ]);
    $code = new NewUserCode;
    $code->organization()->associate($this->organization);
    $code->generate('newperson');
    $code->status = 'sent';
    $code->save();

    $this->get('/public/setpassword/'.$code->code)->assertOk();

    expect(app()->getLocale())->toBe('es');
});
