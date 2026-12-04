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
use App\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TestSupports;

/**
 * An app of the organization, that hands out its registration link when $open.
 *
 * @param  array<string, mixed>  $application  attributes of the application itself
 * @param  array<string, mixed>  $instance  attributes of the organization's copy of it
 * @param  array<string, mixed>  $role  attributes of the role registrants are put in
 */
function appForRegistration(Organization $organization, bool $open = true, array $application = [], array $instance = [], array $role = []): AppInstance
{
    $application = Application::factory()->create($application);
    $role = AppRole::factory()->create(array_merge(['application_id' => $application->id], $role));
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
    appForRegistration($this->organization, application: ['name' => 'Files', 'slug' => 'files', 'short_description' => 'Shared files for the team'], instance: ['label' => 'Team files']);
    appForRegistration($this->organization, application: ['name' => 'Mail', 'slug' => 'mail', 'short_description' => 'Email for everyone']);

    $this->get('/public/org/demo/register')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/OrgRegister')
            ->has('apps', 2)
            // The organization's own name for the app, or the app's when it gave none
            ->where('apps.0.name', 'Team files')
            ->where('apps.0.description', 'Shared files for the team')
            // The app's slug, whatever the organization named it, is what its logo is found by
            ->where('apps.0.slug', 'files')
            ->where('apps.1.name', 'Mail')
            ->where('apps.1.description', 'Email for everyone')
            ->where('apps.1.slug', 'mail'));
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

// -- On the app's page, for the organization's administrators ------------------------------------------

it('tells administrators every app the link hands out, with the role registrants get in each', function () {
    $files = appForRegistration($this->organization,
        application: ['name' => 'Files', 'short_description' => 'Shared files for the team'],
        instance: ['label' => 'Team files'],
        role: ['name' => 'Member', 'description' => 'Can read and upload files']);
    appForRegistration($this->organization, application: ['name' => 'Mail'], role: ['name' => 'User', 'description' => 'A mailbox of their own']);
    appForRegistration($this->organization, open: false, application: ['name' => 'Accounting']);

    $this->actingAs(User::where('username', 'demo')->firstOrFail())
        ->get("/apps/{$files->id}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Organization/Apps/AppEdit')
            ->has('registration_access', 2)
            ->where('registration_access.0.id', $files->id)
            ->where('registration_access.0.name', 'Team files')
            ->where('registration_access.0.description', 'Shared files for the team')
            ->where('registration_access.0.roles', [['name' => 'Member', 'description' => 'Can read and upload files']])
            ->where('registration_access.1.name', 'Mail')
            ->where('registration_access.1.roles', [['name' => 'User', 'description' => 'A mailbox of their own']]));
});

it('includes the app being edited while its own switch is off, so the page can show what turning it on would hand out', function () {
    $closed = appForRegistration($this->organization, open: false, application: ['name' => 'Accounting'], role: ['name' => 'Viewer']);
    appForRegistration($this->organization, application: ['name' => 'Mail']);

    $this->actingAs(User::where('username', 'demo')->firstOrFail())
        ->get("/apps/{$closed->id}/edit")
        ->assertInertia(fn ($page) => $page
            ->where('registration_access', fn ($apps) => collect($apps)->pluck('name')->sort()->values()->all() === ['Accounting', 'Mail'])
            ->where('registration_access', fn ($apps) => collect($apps)->firstWhere('id', $closed->id)['roles'][0]['name'] === 'Viewer'));
});

it('keeps roles out of what the public registration page is sent', function () {
    appForRegistration($this->organization, application: ['name' => 'Files']);

    $this->get('/public/org/demo/register')
        ->assertInertia(fn ($page) => $page->has('apps.0', fn ($app) => $app->hasAll(['name', 'slug', 'description'])->missing('roles')->missing('id')));
});

it('gives the suborganization\'s own link and apps on the page of one of its apps', function () {
    $suborganization = Organization::factory()->create(['slug' => 'branch', 'parent_organization_id' => $this->organization->id]);
    appForRegistration($this->organization, application: ['name' => 'Parent mail']);
    $branch_files = appForRegistration($suborganization, application: ['name' => 'Branch files'], role: ['name' => 'Member']);
    appForRegistration($suborganization, application: ['name' => 'Branch wiki']);

    // Opened by an administrator of the parent, whose own link hands out only the parent's apps
    $this->actingAs(User::where('username', 'demo')->firstOrFail())
        ->get("/apps/{$branch_files->id}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('app.registration_url', route('public.org.register', ['organization' => 'branch']))
            ->where('registration_access', fn ($apps) => collect($apps)->pluck('name')->sort()->values()->all() === ['Branch files', 'Branch wiki'])
            ->where('registration_access', fn ($apps) => collect($apps)->firstWhere('id', $branch_files->id)['roles'][0]['name'] === 'Member'));
});
