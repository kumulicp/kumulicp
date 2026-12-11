<?php

namespace App\Integrations\AccountManagers\Database;

use App\AppInstance;
use App\Group as GroupModel;
use App\Organization as OrganizationModel;
use App\Services\AdditionalStorageService;
use App\Support\AccountManager\GroupManager;
use App\Support\Facades\Organization;
use App\User as UserModel;
use Illuminate\Support\Collection;

class Group extends GroupManager
{
    private OrganizationModel $organization;

    private $auto_save = true;

    /**
     * The organization is the one the group belongs to, which is not always the active one: a parent
     * manages its suborganizations' groups.
     */
    public function __construct(private GroupModel $group, ?OrganizationModel $organization = null)
    {
        $this->organization = $organization ?? Organization::account();
    }

    public function attribute($attribute)
    {
        return $this->group->$attribute;
    }

    public function name()
    {
        return $this->group->name;
    }

    public function categoryName()
    {
        return $this->group->category;
    }

    public function managers()
    {
        return $this->group->members->filter(function ($member) {
            return $member->pivot->role === 'manager';
        });
    }

    public function managerNames()
    {
        return $this->managers()->map(function ($manager) {
            return $manager->username;
        });
    }

    public function members()
    {
        return $this->group->members->filter(function ($member) {
            return $member->pivot->role === 'member';
        })->map(function ($member) {
            return $member->username;
        })->values();
    }

    /**
     * The group's managers become exactly these. Someone who is no longer a manager stays a member, until
     * updateMembers() says otherwise.
     */
    public function updateManagers(array $managers)
    {
        $wanted = $this->usersThatBelong($managers);

        foreach ($this->group->members()->get() as $member) {
            if ($member->pivot->role === 'manager' && ! $wanted->has($member->id)) {
                $this->group->members()->updateExistingPivot($member->id, ['role' => 'member']);
            }
        }

        $this->group->members()->syncWithoutDetaching(
            $wanted->mapWithKeys(fn (UserModel $user) => [$user->id => ['role' => 'manager']])->all()
        );

        $this->group->unsetRelation('members');
    }

    /**
     * The group's members become exactly these, and its managers, who are always members. Anyone else is
     * removed, as with the LDAP driver.
     */
    public function updateMembers(array $members)
    {
        $wanted = $this->usersThatBelong($members)->keys();
        $current = $this->group->members()->get();

        $keep = $wanted->merge($current->filter(fn ($member) => $member->pivot->role === 'manager')->pluck('id'))->unique();

        $this->group->members()->detach($current->pluck('id')->diff($keep)->all());

        // Someone already in the group keeps the role they have
        $this->group->members()->syncWithoutDetaching(
            $keep->diff($current->pluck('id'))->mapWithKeys(fn ($id) => [$id => ['role' => 'member']])->all()
        );

        $this->group->unsetRelation('members');
    }

    /**
     * @param  array<int, string>  $usernames
     * @return Collection<int, UserModel> The users that exist and belong to the group's organization, by id
     */
    private function usersThatBelong(array $usernames)
    {
        return UserModel::whereIn('username', $usernames)->get()
            ->filter(fn (UserModel $user) => $this->belongsToGroupOrganization($user))
            ->keyBy('id');
    }

    /**
     * Only the group's own organization or its suborganizations may
     * manage/belong to a group — mirrors the org/suborg rule used by the
     * view-user/edit-user gates in AuthServiceProvider.
     */
    private function belongsToGroupOrganization(UserModel $user): bool
    {
        return $user->organization_id === $this->organization->id
            || $user->organization?->parent_organization_id === $this->organization->id;
    }

    // Update to new name
    public function updateName(string $name)
    {
        $this->group->name = $name;
    }

    public function updateCategory($category)
    {
        if ($category == $this->categoryName()) {
            return;
        }

        $this->group->category = $category;
        $this->group->save();
    }

    public function updateQuota(AppInstance $app_instance, $quantity)
    {
        if ($additional_storage = $this->additionalStorage($app_instance)) {
            $additional_storage->updateQuantity($quantity);
        }
    }

    public function additionalStorage(AppInstance $app_instance)
    {
        return new AdditionalStorageService($this->organization, 'group', $this->name(), $app_instance);
    }

    public function allAddtionalStorage()
    {
        return new AdditionalStorageService($this->organization, 'group', $this->name());
    }

    public function delete()
    {
        if ($all_additional_storage = $this->allAddtionalStorage()) {
            $all_additional_storage->delete();
        }

        $this->group->delete();
    }

    public function save()
    {
        $this->group->save();
    }

    public function disableAutoSave()
    {
        $this->auto_save = false;

        return $this;
    }
}
