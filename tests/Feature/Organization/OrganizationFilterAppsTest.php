<?php

/*
|--------------------------------------------------------------------------
| The organization filter on the Apps page
|--------------------------------------------------------------------------
|
| Narrowed by the top bar's universal filter, or by the page's own
| `?organization=`, which the universal filter overrides. See
| OrganizationFilterTest for the filter itself.
|
*/

use App\Organization;
use App\User;
use Tests\Support\TestSupports;

beforeEach(function () {
    setupAccountManagerDriver('db');
    $support = new TestSupports;
    $support->seed();
    $support->activateDemoApp();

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

    // The suborganization has an app of its own
    $copy = $support->demo_app->instances()->first()->replicate();
    $copy->organization_id = $this->alpha->id;
    $copy->name = 'alphademo';
    $copy->save();
});

/** The names of the organizations the apps on the Apps page belong to. */
function filterAppsOrganizations($response): array
{
    $listed = [];

    $response->assertInertia(fn ($page) => $page->where('apps', function ($apps) use (&$listed) {
        $listed = collect($apps)->pluck('organization.name')->sort()->values()->all();

        return true;
    }));

    return $listed;
}

it('lists the apps of every organization in the family', function () {
    expect(filterAppsOrganizations($this->get('/apps')))->toBe(['Alpha', 'Demo']);
});

it('narrows the apps to the organization the universal filter is set to', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);
    expect(filterAppsOrganizations($this->get('/apps')))->toBe(['Alpha']);

    $this->post('/organization-filter', ['organization' => 1]);
    expect(filterAppsOrganizations($this->get('/apps')))->toBe(['Demo']);

    $this->post('/organization-filter', ['organization' => null]);
    expect(filterAppsOrganizations($this->get('/apps')))->toBe(['Alpha', 'Demo']);
});

it('narrows the apps to the page filter, and tells the page which it is', function () {
    $response = $this->get('/apps?organization='.$this->alpha->id);

    expect(filterAppsOrganizations($response))->toBe(['Alpha']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', $this->alpha->id));
});

it('ignores the page filter when the universal filter is set', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);

    $response = $this->get('/apps?organization=1');

    expect(filterAppsOrganizations($response))->toBe(['Alpha']);
    $response->assertInertia(fn ($page) => $page->where('organization_filter', null));
});

it('stays on the apps page, empty, when the filter is set to an organization without apps', function () {
    $beta = Organization::factory()->create([
        'slug' => 'beta',
        'parent_organization_id' => 1,
        'plan_id' => 1,
        'type' => Organization::find(1)->type,
        'status' => 'active',
    ]);
    $this->post('/organization-filter', ['organization' => $beta->id]);

    $response = $this->get('/apps')->assertSuccessful();

    expect(filterAppsOrganizations($response))->toBe([]);
});
