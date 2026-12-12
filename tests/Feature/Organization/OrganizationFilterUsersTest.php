<?php

/*
|--------------------------------------------------------------------------
| The organization filter on the Users page
|--------------------------------------------------------------------------
|
| Narrowed by the top bar's universal filter, or by the page's own
| `?organization=`, which the universal filter overrides. See
| OrganizationFilterTest for the filter itself.
|
*/

use App\Organization;
use App\Support\Facades\AccountManager;
use App\User;
use Tests\Support\TestSupports;

beforeEach(function () {
    setupAccountManagerDriver('db');
    (new TestSupports)->seed();

    $this->actingAs(User::where('username', 'demo')->firstOrFail());

    $parent = Organization::find(1);
    $this->alpha = Organization::factory()->create([
        'slug' => 'alpha',
        'name' => 'Alpha',
        'parent_organization_id' => $parent->id,
        'plan_id' => $parent->plan_id,
        'type' => $parent->type,
        'status' => 'active',
    ]);

    AccountManager::account($this->alpha)->users()->add([
        'username' => 'alphauser',
        'first_name' => 'Alpha',
        'last_name' => 'User',
        'name' => 'Alpha User',
        'email' => 'alphauser@example.com',
        'password' => 'password',
    ]);
});

/** The usernames the Users page lists. */
function filterUsersListed($response): array
{
    $listed = [];

    $response->assertInertia(fn ($page) => $page->where('users', function ($users) use (&$listed) {
        $listed = collect($users)->pluck('id')->sort()->values()->all();

        return true;
    }));

    return $listed;
}

it('lists the users of every organization in the family, with their organization', function () {
    $response = $this->get('/users');

    expect(filterUsersListed($response))->toBe(['alphauser', 'demo']);
    $response->assertInertia(fn ($page) => $page
        ->where('multiple_orgs', true)
        ->where('users', fn ($users) => collect($users)->firstWhere('id', 'alphauser')['organization'] === 'Alpha')
    );
});

it('narrows the users to the organization the universal filter is set to', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);
    expect(filterUsersListed($this->get('/users')))->toBe(['alphauser']);

    $this->post('/organization-filter', ['organization' => 1]);
    expect(filterUsersListed($this->get('/users')))->toBe(['demo']);

    $this->post('/organization-filter', ['organization' => null]);
    expect(filterUsersListed($this->get('/users')))->toBe(['alphauser', 'demo']);
});

it('narrows the users to the page filter, and tells the page which it is', function () {
    $response = $this->get('/users?organization='.$this->alpha->id);

    expect(filterUsersListed($response))->toBe(['alphauser']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', $this->alpha->id));
});

it('ignores the page filter when the universal filter is set', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);

    $response = $this->get('/users?organization=1');

    expect(filterUsersListed($response))->toBe(['alphauser']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', null));
});
