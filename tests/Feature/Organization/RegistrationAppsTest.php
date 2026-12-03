<?php

// Phase 2 of docs/plans/self-registration.md, finding 10: say what registering gives access to, on the
// page that asks for the address and in the email that carries the link, instead of only naming the
// organization.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Notifications\OrgRegistrationVerification;
use App\Organization;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TestSupports;

/**
 * An app of the organization, that hands out its registration link when $open.
 *
 * @param  array<string, mixed>  $application  attributes of the application itself
 * @param  array<string, mixed>  $instance  attributes of the organization's copy of it
 */
function appForRegistration(Organization $organization, bool $open = true, array $application = [], array $instance = []): AppInstance
{
    $application = Application::factory()->create($application);
    $role = AppRole::factory()->create(['application_id' => $application->id]);
    $version = AppVersion::factory()->create([
        'application_id' => $application->id,
        'roles' => ['order' => [$role->id], 'default_user_groups' => [$role->id]],
    ]);
    $plan = AppPlan::factory()->create(['application_id' => $application->id]);
    $plan->settings = array_merge($plan->settings, ['self_registration_enabled' => true]);
    $plan->save();

    return AppInstance::factory()->create(array_merge([
        'organization_id' => $organization->id,
        'application_id' => $application->id,
        'version_id' => $version->id,
        'plan_id' => $plan->id,
        'settings' => ['self_registration_enabled' => $open],
    ], $instance));
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
});

it('lists what registering gives access to, by the name the organization gave it', function () {
    appForRegistration($this->organization, application: ['name' => 'Files', 'short_description' => 'Shared files for the team'], instance: ['label' => 'Team files']);
    appForRegistration($this->organization, application: ['name' => 'Mail', 'short_description' => 'Email for everyone']);

    $this->get('/public/org/demo/register')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegister')
            ->has('apps', 2)
            // The organization's own name for the app, or the app's when it gave none
            ->where('apps.0.name', 'Team files')
            ->where('apps.0.description', 'Shared files for the team')
            ->where('apps.1.name', 'Mail')
            ->where('apps.1.description', 'Email for everyone'));
});

it('does not list the apps that are not handed out by the link', function () {
    appForRegistration($this->organization, application: ['name' => 'Files']);
    appForRegistration($this->organization, open: false, application: ['name' => 'Accounting']);

    $this->get('/public/org/demo/register')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('apps', 1)->where('apps.0.name', 'Files'));
});

it('summarizes the apps of one organization only', function () {
    $other = Organization::factory()->create(['slug' => 'other']);
    appForRegistration($this->organization, application: ['name' => 'Files']);
    appForRegistration($other, application: ['name' => 'Their accounting']);

    expect(collect($this->organization->selfRegistrationAppSummaries())->pluck('name')->all())->toBe(['Files'])
        ->and(collect($other->selfRegistrationAppSummaries())->pluck('name')->all())->toBe(['Their accounting']);
});

it('names the apps in the email with the link', function () {
    appForRegistration($this->organization, application: ['name' => 'Files'], instance: ['label' => 'Team files']);
    appForRegistration($this->organization, application: ['name' => 'Mail']);

    $this->post('/public/org/demo/register', ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        OrgRegistrationVerification::class,
        function ($notification, $channels, $notifiable) {
            $lines = implode(' ', $notification->toMail($notifiable)->introLines);

            return str_contains($lines, 'Team files, Mail');
        },
    );
});

it('keeps the link as the way in, whatever else the email says', function () {
    appForRegistration($this->organization);

    $this->post('/public/org/demo/register', ['email' => 'new@example.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(
        OrgRegistrationVerification::class,
        function ($notification, $channels, $notifiable) {
            $mail = $notification->toMail($notifiable);

            return str_ends_with($mail->actionUrl, '/register/verify/'.$notification->token);
        },
    );
});
