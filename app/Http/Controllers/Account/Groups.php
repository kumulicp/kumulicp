<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Rules\GroupNameNotUsed;
use App\Services\Organization\OrganizationFilter;
use App\Support\AccountManager\GroupCatalog;
use App\Support\AccountManager\GroupManager;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Action;
use App\Support\Facades\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Groups extends Controller
{
    public function index(Request $request, OrganizationFilter $filter)
    {
        Gate::authorize('active');

        $organization = Organization::account();

        // Narrowed to one organization by the filter, or the page's own filter, when there is one
        $in_scope = $filter->ids($request->user(), $request);

        // A parent sees, and manages, its suborganizations' groups along with its own
        $categories = GroupCatalog::tag(AccountManager::groups()->all(), $organization);
        if (! in_array($organization->id, $in_scope)) {
            $categories = array_map(fn (array $category) => array_merge($category, ['groups' => []]), $categories);
        }
        foreach ($organization->suborganizations->whereIn('id', $in_scope) as $suborganization) {
            $categories = GroupCatalog::merge(
                $categories,
                GroupCatalog::tag(AccountManager::account($suborganization)->groups()->all(), $suborganization)
            );
        }

        return inertia('Organization/Groups/GroupsList', [
            'categories' => $categories,
            'multiple_orgs' => $organization->suborganizations->isNotEmpty(),
            'organization_filter' => $filter->page($request->user(), $request)?->id,
        ]);
    }

    public function show(Request $request, $group)
    {
        return to_route('groups.edit', ['group' => $group] + $request->only('organization'));
    }

    /**
     * The group a request is about and the organization it belongs to.
     *
     * A group is found in the active organization first. A parent can also reach its suborganizations'
     * groups: one with the same name in the parent wins, and `organization` picks a suborg's explicitly.
     * Only the organization itself or one of its suborganizations can be picked.
     *
     * @return array{0: \App\Organization, 1: GroupManager}|null
     */
    private function resolve(Request $request, string $slug): ?array
    {
        $organization = Organization::account();

        if ($request->filled('organization')) {
            $target = \App\Organization::find($request->input('organization'));

            if (! $target || ! ($target->is($organization) || $target->parent_organization_id === $organization->id)) {
                return null;
            }

            $group = AccountManager::account($target)->groups()->find($slug);

            return $group ? [$target, $group] : null;
        }

        if ($group = AccountManager::groups()->find($slug)) {
            return [$organization, $group];
        }

        $matches = [];
        foreach ($organization->suborganizations as $suborganization) {
            if ($group = AccountManager::account($suborganization)->groups()->find($slug)) {
                $matches[] = [$suborganization, $group];
            }
        }

        // The same name in several suborganizations needs the organization to be named
        return count($matches) === 1 ? $matches[0] : null;
    }

    /** What a redirect to a group needs to find it again. */
    private function parameters(\App\Organization $group_organization, string $slug): array
    {
        return $group_organization->is(Organization::account())
            ? ['group' => $slug]
            : ['group' => $slug, 'organization' => $group_organization->id];
    }

    public function store(Request $request, OrganizationFilter $filter)
    {
        Gate::authorize('active');

        // Which organization the group is for decides what name is taken and which apps hear of it
        $organization = $this->creationTarget($request, $filter);

        /* Validate */
        $validatedData = $request->validate([
            'name' => ['required', 'max:100', 'not_regex:/[\/\\\\]/', new GroupNameNotUsed($organization)],
            'category' => 'required|in:departments,teams,projects,ministries,others',
        ]);

        // Check if groups ou exists and create if not
        $group = AccountManager::account($organization)->groups()->add($validatedData);

        foreach ($organization->active_apps() as $app) {
            Action::dispatch($app->application->slug, 'process_group_options', [$app, $group, $request->all()]);
        }

        return to_route('groups.edit', $this->parameters($organization, $validatedData['name']));
    }

    /**
     * The organization a new group is for: the one asked for, else the one the filter is set to, else the user's
     * own. A parent can make groups for its suborganizations; nobody can for an organization outside their own.
     */
    private function creationTarget(Request $request, OrganizationFilter $filter): \App\Organization
    {
        $user = $request->user();

        if (! $request->filled('organization')) {
            return $filter->selected($user, $request) ?? $user->organization;
        }

        $target = $filter->options($user)->firstWhere('id', (int) $request->input('organization'));

        if (! $target) {
            throw ValidationException::withMessages(['organization' => __('messages.rule.org_suborganization')]);
        }

        return $target;
    }

    public function edit(Request $request, $group)
    {
        Gate::authorize('active');

        $resolved = $this->resolve($request, $group);
        if (! $resolved) {
            return redirect('/groups')->with('error', __('organization.group.not_found'));
        }
        [$organization, $group] = $resolved;

        $managers = $group->managerNames();
        $members = $group->members();
        $category = $group->categoryName();

        $users = AccountManager::account($organization)->users()->collect()->map(function ($user) {
            return [
                'text' => $user->attribute('name'),
                'value' => $user->attribute('username'),
            ];
        });

        $extensions = [];
        foreach ($organization->active_apps() as $app) {
            if ($app->extensionExists('groups')) {
                foreach ($app->extension('groups', ['name' => $group->attribute('slug'), 'action' => 'update']) as $option) {
                    $extensions[] = $option;
                }
            }
        }

        return inertia('Organization/Groups/GroupEdit', [
            'group' => [
                'slug' => $group->attribute('slug'),
                'name' => $group->attribute('name'),
                'organization_id' => $organization->id,
                'organization' => $organization->name,
            ],
            'managers' => $managers,
            'members' => $members,
            'category' => $category,
            'users' => $users,
            'extensions' => $extensions,
        ]);
    }

    public function update(Request $request, $group_name)
    {
        Gate::authorize('active');

        $resolved = $this->resolve($request, $group_name);
        if (! $resolved) {
            return redirect('/groups')->with('error', __('organization.group.not_found'));
        }
        [$organization, $group] = $resolved;
        $groups = AccountManager::account($organization)->groups();

        /* Validate */
        $validator = Validator::make($request->all(), [
            'original_name' => 'required', // TODO: Check if original name exists
            'name' => ['required', 'max:100', 'not_regex:/[\/\\\\]/'],
            'category' => 'required|in:departments,teams,projects,ministries,others',
            'managers' => 'array',
            'members' => 'array',
            'extensions' => 'array|nullable',
        ]);

        $validator->after(function ($validator) use ($groups) {
            $validatedData = $validator->validated();
            if ($validatedData['original_name'] != $validatedData['name'] && $groups->find($validatedData['name'])) {
                $validator->errors()->add(
                    'name', $validatedData['name'].' already exists!'
                );
            }
        });
        $validatedData = $validator->validate();

        // Update Group settings
        $group->disableAutoSave();
        $group->updateManagers($validatedData['managers']);
        $group->updateMembers($validatedData['members']);
        $group->updateName($validatedData['name']);
        $group->updateCategory($validatedData['category']);
        $group->save();

        $active_apps = $organization->active_apps();

        $task = null;
        foreach ($active_apps as $app) {
            Action::dispatch($app->application->slug, 'process_group_options', [$app, $group, $request->all()]);
        }

        return to_route('groups.edit', $this->parameters($organization, $group->attribute('slug')))->with('success', __('organization.group.updated', ['group' => $validatedData['name']]));
    }

    public function destroy(Request $request, $group_name)
    {
        Gate::authorize('active');

        $resolved = $this->resolve($request, $group_name);

        if ($resolved) {
            [$organization, $group] = $resolved;

            foreach ($organization->active_apps() as $app) {
                Action::dispatch($app->application->slug, 'process_group_options', [$app, $group, ['original_name' => $group_name, 'group_name' => $group_name, 'action' => 'remove']]);
            }
            $group->delete();
        }

        return redirect('/groups')->with('success', __('organization.group.deleted', ['group' => $group_name]));
    }
}
