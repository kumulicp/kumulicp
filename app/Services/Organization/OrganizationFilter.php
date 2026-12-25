<?php

namespace App\Services\Organization;

use App\Organization;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Which organizations a user is looking at.
 *
 * A parent's lists mix its own data with its suborganizations'. A user can narrow them to one organization in
 * two ways: the universal filter, kept in the session and applied to every list, or a filter on a single page
 * (`?organization=<id>`). With the universal filter set, the page filters are not offered and their parameter is
 * ignored, so the two never disagree. It only changes what a list shows: it does not authorize anything.
 *
 * Only the user's own organization and its suborganizations can be chosen, so a crafted id can't widen a list.
 */
class OrganizationFilter
{
    public const SESSION_KEY = 'organization_filter';

    /**
     * The organizations a user can choose to look at: their own and its suborganizations that are not
     * deactivated. A user whose organization has no suborganizations has nothing to choose, so no filter.
     *
     * @return Collection<int, Organization>
     */
    public function options(User $user): Collection
    {
        $own = $user->organization;

        return collect([$own])->merge($own->suborganizations()->notDeactivated()->orderBy('name')->get())->values();
    }

    public function enabled(User $user): bool
    {
        return $this->options($user)->count() > 1;
    }

    /**
     * The organization the universal filter is set to, or null for all of them.
     */
    public function selected(User $user, Request $request): ?Organization
    {
        $id = $request->session()->get(self::SESSION_KEY);

        // Dropped when it can't be chosen any more, like a suborganization deactivated since
        return $id ? $this->options($user)->firstWhere('id', (int) $id) : null;
    }

    /**
     * Set the universal filter to an organization, or to all of them with null. False when it can't be chosen.
     */
    public function select(User $user, Request $request, ?int $organization_id): bool
    {
        if ($organization_id === null) {
            $request->session()->forget(self::SESSION_KEY);

            return true;
        }

        if (! $this->options($user)->contains('id', $organization_id)) {
            return false;
        }

        $request->session()->put(self::SESSION_KEY, $organization_id);

        return true;
    }

    /**
     * The organization a page's own filter is set to, which only counts when the universal filter is not set.
     */
    public function page(User $user, Request $request): ?Organization
    {
        if ($this->selected($user, $request) || ! $request->filled('organization')) {
            return null;
        }

        return $this->options($user)->firstWhere('id', (int) $request->input('organization'));
    }

    /**
     * The ids of the organizations a list should show: the universal filter's, else the page's, else the
     * whole family, deactivated suborganizations included.
     *
     * @return array<int, int>
     */
    public function ids(User $user, Request $request): array
    {
        $organization = $this->selected($user, $request) ?? $this->page($user, $request);

        if ($organization) {
            return [$organization->id];
        }

        return $user->organization->allOrganizationIds();
    }

    /**
     * What every page is told, for the top bar and the page filters.
     *
     * @return array{enabled: bool, selected: ?array{id: int, name: string}, options: array<int, array{id: int, name: string, is_suborganization: bool}>}
     */
    public function shared(User $user, Request $request): array
    {
        $selected = $this->selected($user, $request);

        return [
            'enabled' => $this->enabled($user),
            'selected' => $selected ? ['id' => $selected->id, 'name' => $selected->name] : null,
            'options' => $this->options($user)->map(fn (Organization $organization) => [
                'id' => $organization->id,
                'name' => $organization->name,
                'is_suborganization' => (bool) $organization->parent_organization_id,
            ])->all(),
        ];
    }
}
