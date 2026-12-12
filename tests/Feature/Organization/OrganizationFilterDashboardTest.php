<?php

/*
|--------------------------------------------------------------------------
| The organization filter on the dashboard
|--------------------------------------------------------------------------
|
| The dashboard counts the organization's own users, groups, apps and
| mailboxes. With the top bar's filter set to an organization, they are that
| organization's, and the page says so. The dashboard is not a list, so it has
| no filter of its own. See OrganizationFilterTest for the filter itself.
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

    // One group for the parent, two for the suborganization
    AccountManager::groups()->add(['name' => 'parent-team', 'category' => 'others']);
    AccountManager::account($this->alpha)->groups()->add(['name' => 'alpha-team', 'category' => 'others']);
    AccountManager::account($this->alpha)->groups()->add(['name' => 'alpha-crew', 'category' => 'others']);
});

/** How many groups the dashboard counts. */
function filterDashboardGroups($response): int
{
    $count = null;

    $response->assertInertia(fn ($page) => $page->where('info_blocks', function ($blocks) use (&$count) {
        $count = collect($blocks)->first(fn ($block) => str_starts_with($block['label'], 'Group'))['value'];

        return true;
    }));

    return $count;
}

it('counts the organization own groups when nothing is filtered', function () {
    $response = $this->get('/')->assertInertia(fn ($page) => $page->where('scope', null));

    expect(filterDashboardGroups($response))->toBe(1);
});

it('counts the groups of the organization the universal filter is set to, and says so', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);

    $response = $this->get('/')->assertInertia(fn ($page) => $page->where('scope.name', 'Alpha'));

    expect(filterDashboardGroups($response))->toBe(2);
});

it('goes back to the organization own counts when the filter is cleared', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);
    $this->post('/organization-filter', ['organization' => null]);

    $response = $this->get('/')->assertInertia(fn ($page) => $page->where('scope', null));

    expect(filterDashboardGroups($response))->toBe(1);
});

it('ignores a page filter, which the dashboard does not have', function () {
    $response = $this->get('/?organization='.$this->alpha->id)->assertInertia(fn ($page) => $page->where('scope', null));

    expect(filterDashboardGroups($response))->toBe(1);
});
