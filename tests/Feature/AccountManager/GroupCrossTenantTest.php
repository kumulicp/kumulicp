<?php

use App\Organization;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Organization as OrganizationFacade;
use App\User;
use Tests\Support\TestSupports;

beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();
    OrganizationFacade::setOrganization(Organization::find(1));
});

it('does not attach a user from another organization as group manager or member', function () {
    $otherOrgUser = User::factory()->create(['username' => 'other-org-user']);

    $group = AccountManager::accounts()->groups()->add(['name' => 'cross-tenant-group', 'category' => 'others']);

    $group->updateMembers([$otherOrgUser->username]);
    $group->updateManagers([$otherOrgUser->username]);

    expect($group->members()->all())->not->toContain($otherOrgUser->username)
        ->and($group->managerNames()->all())->not->toContain($otherOrgUser->username);
});

it('skips a nonexistent username without throwing', function () {
    $group = AccountManager::accounts()->groups()->add(['name' => 'skip-missing-user-group', 'category' => 'others']);

    $group->updateMembers(['this-username-does-not-exist']);
    $group->updateManagers(['this-username-does-not-exist']);

    expect($group->members()->all())->toBeEmpty()
        ->and($group->managerNames()->all())->toBeEmpty();
});

function groupMember(string $username): User
{
    return User::factory()->create(['username' => $username, 'organization_id' => 1]);
}

it('makes the managers and members exactly the lists it is given', function () {
    groupMember('ann');
    groupMember('bob');
    groupMember('cat');
    $group = AccountManager::accounts()->groups()->add(['name' => 'replace-group', 'category' => 'others']);

    $group->updateManagers(['ann']);
    $group->updateMembers(['bob', 'cat']);

    $group = AccountManager::groups()->find('replace-group');
    expect($group->managerNames()->values()->all())->toBe(['ann'])
        ->and($group->members()->values()->sort()->all())->toBe(['bob', 'cat']);

    // cat leaves, and ann stops managing but is still wanted as a member
    $group->updateManagers([]);
    $group->updateMembers(['ann', 'bob']);

    $group = AccountManager::groups()->find('replace-group');
    expect($group->managerNames()->all())->toBeEmpty()
        ->and($group->members()->values()->sort()->values()->all())->toBe(['ann', 'bob']);
});

it('keeps a manager in the group when the members are replaced', function () {
    groupMember('ann');
    groupMember('bob');
    $group = AccountManager::accounts()->groups()->add(['name' => 'manager-stays-group', 'category' => 'others']);
    $group->updateManagers(['ann']);
    $group->updateMembers(['bob']);

    $group->updateMembers([]);

    $group = AccountManager::groups()->find('manager-stays-group');
    expect($group->managerNames()->values()->all())->toBe(['ann'])
        ->and($group->members()->all())->toBeEmpty();
});

it('does not turn a manager into a member when the members are listed again', function () {
    groupMember('ann');
    $group = AccountManager::accounts()->groups()->add(['name' => 'role-kept-group', 'category' => 'others']);
    $group->updateManagers(['ann']);

    $group->updateMembers(['ann']);

    expect(AccountManager::groups()->find('role-kept-group')->managerNames()->values()->all())->toBe(['ann']);
});
