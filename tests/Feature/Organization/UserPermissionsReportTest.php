<?php

// The organization's first report: everyone in it and the permissions each of them has, to be filtered
// by app and access type on the page. The roles come from the account manager, so these hand the report
// the roles to find; reading them out of the directory is checked with the LDAP driver, in
// tests/Feature/AccountManager/UserPermissionsReportTest.php.

use App\AppRole;
use App\Integrations\AccountManagers\Database\Users as DatabaseUsers;
use App\Organization;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Menu;
use App\Support\Reports\UserPermissionsReport;
use App\User;
use Tests\Support\TestSupports;

beforeEach(function () {
    setupAccountManagerDriver('db');
    $this->support = new TestSupports;
    $this->support->seed();
    $this->support->activateDemoApp();
    $this->support->createDemoAppPlans();
    $this->support->createBase2Plan();
    $this->support->addUsers();

    $this->actingAs(User::where('username', 'demo')->firstOrFail());
    $this->instance = $this->support->demo_app->instances()->first();
});

/**
 * Makes the account manager find these roles for the users, as the directory would: [username => [role slugs]]
 */
function holdingRoles(array $assignments): void
{
    $users = Mockery::mock(DatabaseUsers::class, [Organization::find(1)])->makePartial();
    $users->shouldReceive('appRoleAssignments')->andReturn(
        collect($assignments)->map(fn (array $slugs) => array_map(fn (string $slug) => AppRole::where('slug', $slug)->firstOrFail(), $slugs))->all()
    );

    AccountManager::partialMock()->shouldReceive('users')->andReturn($users);
}

function reportEntry(array $report, string $username, int|string $app): ?array
{
    $user = collect($report['users'])->firstWhere('id', $username);

    return collect($user['entries'])->firstWhere('app', $app);
}

it('is for people who are signed in', function () {
    auth()->logout();

    $this->get('/reports/user-permissions')->assertRedirect('/login');
});

it('has the report in the organization menu', function () {
    $urls = collect(Menu::build('organization'))
        ->filter(fn ($item) => $item['perm'])
        ->flatMap(fn ($item) => collect($item['submenu'] ?? [])->filter(fn ($sub) => $sub['perm'])->pluck('url'))
        ->all();

    expect($urls)->toContain('/reports/user-permissions');
});

it('takes /reports to the one report there is', function () {
    $this->get('/reports')->assertRedirect('/reports/user-permissions');
});

it('shows the report page with everyone in the organization', function () {
    $this->get('/reports/user-permissions')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Organization/Reports/UserPermissions')
            ->has('report.apps')
            ->has('report.access_types')
            ->has('report.users')
            ->where('report.users', fn ($users) => collect($users)->pluck('id')->contains('demo')
                && collect($users)->pluck('id')->contains('testing1')
                && collect($users)->pluck('id')->contains('testing2'))
        );
});

it('lists the control panel and each app that is up among the apps to filter by', function () {
    $report = (new UserPermissionsReport)->build();

    expect($report['apps'][0]['id'])->toBe('control_panel')
        ->and(collect($report['apps'])->pluck('id'))->toContain($this->instance->id);
});

it('offers the access types to filter by, without the one for no access', function () {
    $values = collect((new UserPermissionsReport)->build()['access_types'])->pluck('value');

    expect($values)->toContain('standard')
        ->and($values)->not->toContain('none');
});

it('shows who can use the control panel', function () {
    $entry = reportEntry((new UserPermissionsReport)->build(), 'demo', 'control_panel');

    expect($entry)->not->toBeNull()
        ->and($entry['access_type'])->toBeNull()
        ->and($entry['roles'])->toContain(__('organization.reports.user_permissions.control_panel_access'));
});

it('gives each person the roles they hold in an app, and the highest access type those come to', function () {
    holdingRoles([
        'testing1' => ['minimal_demo_role', 'demo_role'],
        'testing2' => ['minimal_demo_role'],
    ]);

    $report = (new UserPermissionsReport)->build();

    $first = reportEntry($report, 'testing1', $this->instance->id);
    $second = reportEntry($report, 'testing2', $this->instance->id);

    expect($first['roles'])->toBe(['Demo Role', 'Minimal Demo Role'])
        ->and($first['access_type'])->toBe('standard')
        ->and($second['roles'])->toBe(['Minimal Demo Role'])
        ->and($second['access_type'])->not->toBeNull();
});

it('leaves people with no roles in an app out of it, but still lists them', function () {
    holdingRoles(['testing1' => ['demo_role']]);

    $report = (new UserPermissionsReport)->build();

    expect(reportEntry($report, 'testing2', $this->instance->id))->toBeNull()
        ->and(collect($report['users'])->pluck('id'))->toContain('testing2');
});

it('shows the role that was picked and not the roles it implies', function () {
    $role = AppRole::where('slug', 'demo_role')->firstOrFail();
    $role->implied_roles()->sync([AppRole::where('slug', 'minimal_demo_role')->firstOrFail()->id]);
    $role->ignore_role = true;
    $role->save();

    holdingRoles(['testing1' => ['demo_role', 'minimal_demo_role']]);

    $entry = reportEntry((new UserPermissionsReport)->build(), 'testing1', $this->instance->id);

    expect($entry['roles'])->toBe(['Demo Role']);
});

it('leaves out apps that are not up', function () {
    $this->instance->status = 'deactivated';
    $this->instance->save();
    holdingRoles(['testing1' => ['demo_role']]);

    $report = (new UserPermissionsReport)->build();

    expect(collect($report['apps'])->pluck('id'))->not->toContain($this->instance->id)
        ->and(reportEntry($report, 'testing1', $this->instance->id))->toBeNull();
});
