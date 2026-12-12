<?php

// A new organization used to get a menu of its own and a welcome page of its own. It has the same menu as everyone,
// and the welcome page is a card on the dashboard, until it is read.

use App\Organization;
use App\Support\Facades\Menu;
use App\Support\Facades\Settings;
use App\User;
use Illuminate\Support\Facades\Facade;
use Tests\Support\TestSupports;

/** The next request is made by the admin as they are now, with nothing remembered about the organization before */
function welcomeForgetOrganization(): void
{
    app()->forgetScopedInstances();
    Facade::clearResolvedInstances();
    test()->actingAs(User::where('username', 'demo')->firstOrFail());
}

beforeEach(function () {
    (new TestSupports)->seed();

    $this->organization = Organization::find(1);
    $this->organization->status = 'new';
    $this->organization->save();

    Settings::update('welcome_page', '<p>Welcome to the panel</p>');

    welcomeForgetOrganization();
});

it('shows the welcome page on the dashboard of a new organization, and does not send it elsewhere', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Organization/Dashboard/AccountDashboard')
            ->where('welcome_page', '<p>Welcome to the panel</p>'));
});

it('does not show it once the organization has chosen its plan', function () {
    $this->get('/')->assertInertia(fn ($page) => $page->where('welcome_page', '<p>Welcome to the panel</p>'));

    $this->organization->status = 'active';
    $this->organization->save();
    welcomeForgetOrganization();

    $this->get('/')->assertInertia(fn ($page) => $page->where('welcome_page', null));
});

it('does not show it when there is no welcome page', function () {
    Settings::remove('welcome_page');
    welcomeForgetOrganization();

    $this->get('/')->assertInertia(fn ($page) => $page->where('welcome_page', null));
});

it('stops showing it once the organization has pressed Got it, and keeps it for good', function () {
    $this->get('/')->assertInertia(fn ($page) => $page->where('welcome_page', '<p>Welcome to the panel</p>'));

    $this->post('/welcome/dismiss')->assertRedirect();

    expect($this->organization->fresh()->setting('welcome_dismissed'))->toBeTrue();

    welcomeForgetOrganization();
    $this->get('/')->assertInertia(fn ($page) => $page->where('welcome_page', null));
    $this->get('/')->assertInertia(fn ($page) => $page->where('welcome_page', null));
});

it('only dismisses it for the organization that pressed Got it', function () {
    $other = Organization::factory()->create(['slug' => 'other', 'status' => 'new']);

    $this->post('/welcome/dismiss');

    expect($other->fresh()->setting('welcome_dismissed'))->toBeNull();
});

it('sends the old welcome page address to the dashboard', function () {
    $this->get('/welcome')->assertRedirect('/');
});

it('gives a new organization the same menu as any other', function () {
    $menu = Menu::organization();

    foreach (['dashboard', 'apps', 'users', 'groups', 'settings'] as $item) {
        expect($menu[$item]['perm'])->toBeTrue("{$item} is in the menu of a new organization");
    }

    // The entries that only a new organization had
    expect($menu)->not->toHaveKeys(['welcome', 'plans', 'organizations']);
});
