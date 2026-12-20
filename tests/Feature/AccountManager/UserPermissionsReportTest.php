<?php

use App\AppInstance;
use App\AppRole;
use App\Jobs\Applications\AddLdapGroups;
use App\Support\Facades\AccountManager;
use App\Support\Reports\UserPermissionsReport;
use App\User;
use Tests\Support\TestSupports;

// Who holds which roles is read out of the app's role groups in the directory, so this only means
// something on the LDAP driver
beforeEach(function () {
    setupAccountManagerDriver('ldap');
    $this->support = new TestSupports;
    $this->support->seed();
    $this->actingAs(User::where('username', 'demo')->firstOrFail());
    $this->support->activateDemoApp();
    $this->support->addUsers();
    $this->instance = $this->support->demo_app->instances()->where('organization_id', 1)->first();
    (new AddLdapGroups($this->instance))->handle();
});

afterEach(function () {
    $this->support->cleanLdap();
});

function givePermissions(AppInstance $instance, string $username, array $slugs): void
{
    test()->actingAs(User::where('username', 'demo')->firstOrFail())
        ->post("/users/{$username}/permissions", ['permission' => [$instance->id => $slugs]])
        ->assertRedirect();
}

it('reads who holds which roles from the app\'s groups', function () {
    givePermissions($this->instance, 'testing1', ['demo_role']);

    $assignments = AccountManager::users()->appRoleAssignments($this->instance);

    expect(array_keys($assignments))->toBe(['testing1'])
        ->and(collect($assignments['testing1'])->pluck('slug')->all())->toBe(['demo_role']);
});

it('finds nobody before anyone is given a role', function () {
    expect(AccountManager::users()->appRoleAssignments($this->instance))->toBe([]);
});

it('reports the roles people were given, and not the ones they were not', function () {
    givePermissions($this->instance, 'testing1', ['demo_role']);

    $report = (new UserPermissionsReport)->build();
    $entry = fn (string $username) => collect(collect($report['users'])->firstWhere('id', $username)['entries'])->firstWhere('app', $this->instance->id);

    expect($entry('testing1')['roles'])->toBe(['Demo Role'])
        ->and($entry('testing1')['access_type'])->toBe('standard')
        ->and($entry('testing2'))->toBeNull();
});

it('shows the role that was picked and not the one it implies, though both are in the groups', function () {
    $role = AppRole::where('slug', 'demo_role')->first();
    $role->implied_roles()->sync([AppRole::where('slug', 'minimal_demo_role')->first()->id]);
    $role->ignore_role = true;
    $role->save();

    givePermissions($this->instance, 'testing1', ['demo_role']);

    $assignments = AccountManager::users()->appRoleAssignments($this->instance);
    $report = (new UserPermissionsReport)->build();
    $entry = collect(collect($report['users'])->firstWhere('id', 'testing1')['entries'])->firstWhere('app', $this->instance->id);

    expect(collect($assignments['testing1'])->pluck('slug')->sort()->values()->all())->toBe(['demo_role', 'minimal_demo_role'])
        ->and($entry['roles'])->toBe(['Demo Role']);
});

it('shows the report page', function () {
    givePermissions($this->instance, 'testing1', ['demo_role']);

    $this->get('/reports/user-permissions')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Organization/Reports/UserPermissions')->has('report.users'));
});
