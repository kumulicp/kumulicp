<?php

// Phase 2 of docs/plans/self-registration.md, finding 13: a link that is not open says so, in place of a
// page that looks like it was never there. A form sent after it closed goes back to that page.

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Organization;
use App\OrgUserRegistration;
use App\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\TestSupports;

/** An app of the organization, that hands out its registration link when $open. */
function closedTestApp(Organization $organization, bool $open): AppInstance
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

    return AppInstance::factory()->create([
        'organization_id' => $organization->id,
        'application_id' => $application->id,
        'version_id' => $version->id,
        'plan_id' => $plan->id,
        'settings' => ['self_registration_enabled' => $open],
    ]);
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    $this->base = '/public/org/demo/register';
    RateLimiter::clear('org-register:demo:127.0.0.1');
    Notification::fake();
});

/** Makes the organization one that is not taking registrations, in one of the ways it can be. */
function closeRegistration(string $how): void
{
    $organization = Organization::find(1);

    match ($how) {
        'no app hands out the link' => closedTestApp($organization, open: false),
        'the organization has no app' => null,
        'the organization is deactivated' => (function () use ($organization) {
            closedTestApp($organization, open: true);
            $organization->status = 'deactivated';
            $organization->save();
        })(),
    };
}

dataset('ways_to_be_closed', [
    'no app hands out the link',
    'the organization has no app',
    'the organization is deactivated',
]);

it('says registration is closed to someone following the link', function (string $how) {
    closeRegistration($how);
    $token = OrgUserRegistration::generate(Organization::find(1), 'new@example.com')->plainToken;

    foreach ([$this->base, $this->base.'/pending', $this->base.'/verify/'.$token] as $url) {
        $this->get($url)
            ->assertNotFound()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/OrgRegisterClosed')
                ->where('organization.name', 'Demo')
                ->where('organization.slug', 'demo'));
    }
})->with('ways_to_be_closed');

it('sends a form that is sent after it closed back to the page that says so', function (string $how) {
    closeRegistration($how);
    $token = OrgUserRegistration::generate(Organization::find(1), 'new@example.com')->plainToken;

    $this->post($this->base, ['email' => 'new@example.com'])->assertRedirect($this->base);
    $this->post($this->base.'/verify/'.$token, [
        'username' => 'newperson',
        'first_name' => 'New',
        'last_name' => 'Person',
    ])->assertRedirect($this->base);

    Notification::assertNothingSent();
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
})->with('ways_to_be_closed');

it('does not show the closed page while an app hands out the link', function () {
    closedTestApp($this->organization, open: true);

    $this->get($this->base)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/OrgRegister'));
});

it('does not say an organization exists when it does not', function () {
    $response = $this->get('/public/org/not-an-organization/register');

    $response->assertNotFound();
    expect($response->getContent())->not->toContain('OrgRegisterClosed');
});

it('opens the page again once an app hands out the link', function () {
    $app = closedTestApp($this->organization, open: false);
    $this->get($this->base)->assertNotFound();

    $app->updateSetting('self_registration_enabled', true);

    $this->get($this->base)->assertOk();
});
