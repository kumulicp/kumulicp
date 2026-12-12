<?php

/*
|--------------------------------------------------------------------------
| The organization filter on the Domains page
|--------------------------------------------------------------------------
|
| Narrowed by the top bar's universal filter, or by the page's own
| `?organization=`, which the universal filter overrides. See
| OrganizationFilterTest for the filter itself.
|
*/

use App\Organization;
use App\OrgDomain;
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

    foreach ([[1, 'parent.example'], [$this->alpha->id, 'alpha.example']] as [$organization_id, $name]) {
        OrgDomain::factory()->create([
            'organization_id' => $organization_id,
            'name' => $name,
            'host' => $name,
            'type' => 'connection',
            'status' => 'active',
        ]);
    }
});

/** The names of the domains the Domains page lists. */
function filterDomainsListed($response): array
{
    $listed = [];

    $response->assertInertia(fn ($page) => $page->where('domains', function ($domains) use (&$listed) {
        $listed = collect($domains)->pluck('name')->sort()->values()->all();

        return true;
    }));

    return $listed;
}

it('lists the domains of every organization in the family', function () {
    expect(filterDomainsListed($this->get('/settings/domains')))->toBe(['alpha.example', 'parent.example']);
});

it('narrows the domains to the organization the universal filter is set to', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);
    expect(filterDomainsListed($this->get('/settings/domains')))->toBe(['alpha.example']);

    $this->post('/organization-filter', ['organization' => 1]);
    expect(filterDomainsListed($this->get('/settings/domains')))->toBe(['parent.example']);

    $this->post('/organization-filter', ['organization' => null]);
    expect(filterDomainsListed($this->get('/settings/domains')))->toBe(['alpha.example', 'parent.example']);
});

it('narrows the domains to the page filter, and tells the page which it is', function () {
    $response = $this->get('/settings/domains?organization='.$this->alpha->id);

    expect(filterDomainsListed($response))->toBe(['alpha.example']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', $this->alpha->id));
});

it('ignores the page filter when the universal filter is set', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);

    $response = $this->get('/settings/domains?organization=1');

    expect(filterDomainsListed($response))->toBe(['alpha.example']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', null));
});
