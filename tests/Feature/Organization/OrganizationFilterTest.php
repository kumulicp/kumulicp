<?php

/*
|--------------------------------------------------------------------------
| The organization filter
|--------------------------------------------------------------------------
|
| A parent's lists mix its own data with its suborganizations'. The top bar's
| universal filter, kept in the session, narrows every list to one
| organization, and a list can also be narrowed by its own `?organization=`.
| With the universal filter set, the page's own is ignored. Only the user's own
| organization and its active suborganizations can be chosen
| (docs/suborganizations-production-plan.md, 3.4).
|
| The Groups page is the first list to use it, so it is what these tests look
| at, along with the props every page is given.
|
*/

use App\Organization;
use App\Support\Facades\AccountManager;
use App\User;
use Tests\Support\TestSupports;

beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();

    $this->user = User::where('username', 'demo')->firstOrFail();
    $this->actingAs($this->user);
});

function filterSuborganization(string $slug, array $overrides = []): Organization
{
    $parent = Organization::find(1);

    return Organization::factory()->create($overrides + [
        'slug' => $slug,
        'name' => ucfirst($slug),
        'parent_organization_id' => $parent->id,
        'plan_id' => $parent->plan_id,
        'type' => $parent->type,
        'status' => 'active',
    ]);
}

function filterGroupsPage($test, string $url = '/groups')
{
    return $test->get($url)->assertInertia(fn ($page) => $page->component('Organization/Groups/GroupsList'));
}

/** The names of the groups a Groups page lists, in any category. */
function filterGroupNames($response): array
{
    $names = [];

    $response->assertInertia(fn ($page) => $page->where('categories', function ($categories) use (&$names) {
        $names = collect($categories)->flatMap(fn ($category) => collect($category['groups'])->pluck('name'))->sort()->values()->all();

        return true;
    }));

    return $names;
}

// What every page is told

it('offers no filter to an organization without suborganizations', function () {
    filterGroupsPage($this)->assertInertia(fn ($page) => $page
        ->where('org_filter.enabled', false)
        ->where('org_filter.selected', null)
        ->has('org_filter.options', 1)
    );
});

it('offers the organization and its active suborganizations', function () {
    $alpha = filterSuborganization('alpha');
    filterSuborganization('retired', ['status' => 'deactivated']);

    filterGroupsPage($this)->assertInertia(fn ($page) => $page
        ->where('org_filter.enabled', true)
        ->where('org_filter.options', fn ($options) => collect($options)->pluck('id')->all() === [1, $alpha->id])
    );
});

// The universal filter

it('keeps the universal filter in the session and tells every page', function () {
    $alpha = filterSuborganization('alpha');

    $this->post('/organization-filter', ['organization' => $alpha->id])->assertSessionHasNoErrors();

    filterGroupsPage($this)->assertInertia(fn ($page) => $page->where('org_filter.selected.id', $alpha->id));

    $this->post('/organization-filter', ['organization' => null])->assertSessionHasNoErrors();

    filterGroupsPage($this)->assertInertia(fn ($page) => $page->where('org_filter.selected', null));
});

it('refuses an organization the user cannot choose', function () {
    $other = Organization::factory()->create(['plan_id' => Organization::find(1)->plan_id]);
    $retired = filterSuborganization('retired', ['status' => 'deactivated']);

    $this->post('/organization-filter', ['organization' => $other->id])->assertSessionHasErrors('organization');
    $this->post('/organization-filter', ['organization' => $retired->id])->assertSessionHasErrors('organization');

    filterGroupsPage($this)->assertInertia(fn ($page) => $page->where('org_filter.selected', null));
});

it('does not let a suborganization choose its sibling', function () {
    $alpha = filterSuborganization('alpha');
    $beta = filterSuborganization('beta');
    $this->actingAs(User::factory()->create(['organization_id' => $alpha->id, 'email_verified_at' => now()]));

    $this->post('/organization-filter', ['organization' => $beta->id])->assertSessionHasErrors('organization');
});

// A list narrowed by it

it('shows the groups of every organization in the family by default', function () {
    $alpha = filterSuborganization('alpha');
    AccountManager::groups()->add(['name' => 'parent-team', 'category' => 'others']);
    AccountManager::account($alpha)->groups()->add(['name' => 'alpha-team', 'category' => 'others']);

    expect(filterGroupNames(filterGroupsPage($this)))->toBe(['alpha-team', 'parent-team']);
});

it('narrows the groups to the organization the universal filter is set to', function () {
    $alpha = filterSuborganization('alpha');
    AccountManager::groups()->add(['name' => 'parent-team', 'category' => 'others']);
    AccountManager::account($alpha)->groups()->add(['name' => 'alpha-team', 'category' => 'others']);

    $this->post('/organization-filter', ['organization' => $alpha->id]);
    expect(filterGroupNames(filterGroupsPage($this)))->toBe(['alpha-team']);

    $this->post('/organization-filter', ['organization' => 1]);
    expect(filterGroupNames(filterGroupsPage($this)))->toBe(['parent-team']);

    $this->post('/organization-filter', ['organization' => null]);
    expect(filterGroupNames(filterGroupsPage($this)))->toBe(['alpha-team', 'parent-team']);
});

it('narrows the groups to the page filter, and tells the page which it is', function () {
    $alpha = filterSuborganization('alpha');
    AccountManager::groups()->add(['name' => 'parent-team', 'category' => 'others']);
    AccountManager::account($alpha)->groups()->add(['name' => 'alpha-team', 'category' => 'others']);

    $response = filterGroupsPage($this, '/groups?organization='.$alpha->id);

    expect(filterGroupNames($response))->toBe(['alpha-team']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', $alpha->id));
});

it('ignores the page filter when the universal filter is set', function () {
    $alpha = filterSuborganization('alpha');
    AccountManager::groups()->add(['name' => 'parent-team', 'category' => 'others']);
    AccountManager::account($alpha)->groups()->add(['name' => 'alpha-team', 'category' => 'others']);

    $this->post('/organization-filter', ['organization' => $alpha->id]);
    $response = filterGroupsPage($this, '/groups?organization=1');

    expect(filterGroupNames($response))->toBe(['alpha-team']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', null));
});

it('ignores a page filter outside the family', function () {
    $other = Organization::factory()->create(['plan_id' => Organization::find(1)->plan_id]);
    AccountManager::groups()->add(['name' => 'parent-team', 'category' => 'others']);

    $response = filterGroupsPage($this, '/groups?organization='.$other->id);

    expect(filterGroupNames($response))->toBe(['parent-team']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', null));
});

// Making a group for an organization

function filterCreateGroup($test, string $name, array $extra = [])
{
    return $test->post('/groups', ['name' => $name, 'category' => 'others'] + $extra);
}

it('makes a group for the suborganization it is asked to', function () {
    $alpha = filterSuborganization('alpha');

    filterCreateGroup($this, 'alpha-team', ['organization' => $alpha->id])->assertSessionHasNoErrors();

    expect(AccountManager::account($alpha)->groups()->find('alpha-team'))->not->toBeNull()
        ->and(AccountManager::groups()->find('alpha-team'))->toBeNull();
});

it('makes a group for the organization the universal filter is set to', function () {
    $alpha = filterSuborganization('alpha');
    $this->post('/organization-filter', ['organization' => $alpha->id]);

    filterCreateGroup($this, 'alpha-team')->assertSessionHasNoErrors();

    expect(AccountManager::account($alpha)->groups()->find('alpha-team'))->not->toBeNull()
        ->and(AccountManager::groups()->find('alpha-team'))->toBeNull();
});

it('makes a group for the user own organization when nothing says otherwise', function () {
    filterSuborganization('alpha');

    filterCreateGroup($this, 'parent-team')->assertSessionHasNoErrors();

    expect(AccountManager::groups()->find('parent-team'))->not->toBeNull();
});

it('refuses to make a group for an organization outside the family', function () {
    $other = Organization::factory()->create(['plan_id' => Organization::find(1)->plan_id]);

    filterCreateGroup($this, 'stray-team', ['organization' => $other->id])->assertSessionHasErrors('organization');

    expect(AccountManager::account($other)->groups()->find('stray-team'))->toBeNull();
});

it('checks the name against the organization the group is for', function () {
    $alpha = filterSuborganization('alpha');
    AccountManager::groups()->add(['name' => 'shared-team', 'category' => 'others']);

    // Free in the suborganization, taken in the parent
    filterCreateGroup($this, 'shared-team', ['organization' => $alpha->id])->assertSessionHasNoErrors();
    filterCreateGroup($this, 'shared-team')->assertSessionHasErrors('name');
});
