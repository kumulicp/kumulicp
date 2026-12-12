<?php

/*
|--------------------------------------------------------------------------
| The organization filter on the subscription pages
|--------------------------------------------------------------------------
|
| The plans page has a section for the organization and one for each of its
| suborganizations, and the summary lists them with what each costs. Both are
| narrowed by the top bar's universal filter, or by the page's own
| `?organization=`, which the universal filter overrides. The invoices are the
| parent's, whatever is shown. See OrganizationFilterTest for the filter itself.
|
| Feature/Subscription's global beforeEach (tests/Pest.php) seeds org 1 and acts
| as the "demo" user ($this->support, $this->user).
|
*/

use App\Organization;

beforeEach(function () {
    setupBillingDriver('fake');

    $parent = Organization::find(1);
    $this->alpha = Organization::factory()->create([
        'slug' => 'alpha',
        'name' => 'Alpha',
        'parent_organization_id' => $parent->id,
        'plan_id' => $this->support->base_1->id,
        'type' => $parent->type,
        'status' => 'active',
        'settings' => ['step' => 4, 'include_in_parent_invoice' => true],
    ]);
});

/** What the plans page shows: whether the organization's own section is there, and the suborganizations' sections. */
function filterPlansShown($response): array
{
    $props = $response->assertOk()->viewData('page')['props'];

    return [$props['show_organization'], collect($props['suborgs'])->pluck('name')->sort()->values()->all()];
}

/** The organizations the summary lists. */
function filterSummaryListed($response): array
{
    return collect($response->assertOk()->viewData('page')['props']['organizations'])->pluck('name')->sort()->values()->all();
}

it('shows the organization and its suborganizations on the plans page', function () {
    expect(filterPlansShown($this->get('/subscription/plans')))->toBe([true, ['Alpha']]);
});

it('narrows the plans page to the organization the universal filter is set to', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);
    expect(filterPlansShown($this->get('/subscription/plans')))->toBe([false, ['Alpha']]);

    $this->post('/organization-filter', ['organization' => 1]);
    expect(filterPlansShown($this->get('/subscription/plans')))->toBe([true, []]);

    $this->post('/organization-filter', ['organization' => null]);
    expect(filterPlansShown($this->get('/subscription/plans')))->toBe([true, ['Alpha']]);
});

it('narrows the plans page to the page filter, and tells the page which it is', function () {
    $response = $this->get('/subscription/plans?organization='.$this->alpha->id);

    expect(filterPlansShown($response))->toBe([false, ['Alpha']]);
    expect($response->viewData('page')['props']['organization_filter'])->toBe($this->alpha->id);
});

it('ignores the page filter on the plans page when the universal filter is set', function () {
    $this->post('/organization-filter', ['organization' => $this->alpha->id]);

    $response = $this->get('/subscription/plans?organization=1');

    expect(filterPlansShown($response))->toBe([false, ['Alpha']]);
    expect($response->viewData('page')['props']['organization_filter'])->toBeNull();
});

it('narrows the summary to the organization the universal filter is set to', function () {
    expect(filterSummaryListed($this->get('/subscription')))->toBe(['Alpha', 'Demo']);

    $this->post('/organization-filter', ['organization' => $this->alpha->id]);
    expect(filterSummaryListed($this->get('/subscription')))->toBe(['Alpha']);

    $this->post('/organization-filter', ['organization' => 1]);
    expect(filterSummaryListed($this->get('/subscription')))->toBe(['Demo']);
});
