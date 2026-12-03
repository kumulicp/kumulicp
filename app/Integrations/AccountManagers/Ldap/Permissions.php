<?php

namespace App\Integrations\AccountManagers\Ldap;

use App\AppInstance;
use App\AppRole;
use App\Contracts\AccountManager\PermissionsContract;
use App\Enums\AccessType;
use App\Integrations\AccountManagers\Ldap\User as LdapAccountUser;
use App\Integrations\Applications\Nextcloud\API\GroupFolders as NextcloudGroupFolders;
use App\Integrations\Applications\Nextcloud\API\Groups as NextcloudGroups;
use App\Integrations\Applications\Nextcloud\API\Users as NextcloudUsers;
use App\Ldap\Actions\Dn;
use App\Ldap\LdapSupport;
use App\Ldap\Models\EmailUser;
use App\Ldap\Models\Group as LdapGroup;
use App\Ldap\Models\OrganizationalUnit;
use App\Ldap\Models\User as LdapUser;
use App\Organization;
use App\Services\AdditionalStorageService;
use App\Support\AccountManager\PermissionsManager;
use App\Support\AccountManager\UserManager;
use App\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LdapRecord\Models\Attributes\DistinguishedName;

class Permissions extends PermissionsManager implements PermissionsContract
{
    private $roles = [];

    private $organization;

    public UserManager $user;

    private LdapAccountUser $ldapUser;

    public function __construct(LdapAccountUser $user)
    {
        $this->organization = $user->organization();
        if (is_a($user->get(), EmailUser::class)) {
            $ldap_user = LdapUser::find($user->getDn());
            if ($ldap_user instanceof LdapUser) {
                $user = new LdapAccountUser($ldap_user);
            }
        }

        $this->user = $user;
        $this->ldapUser = $user;
    }

    public function roles()
    {
        $groups = $this->ldapUser->groups()->get();
        $applications_ou = OrganizationalUnit::find(Dn::create($this->organization, 'applications'));
        foreach ($groups as $group) {
            if ($group->isDescendantOf($applications_ou) && $group->getParentDn() != $applications_ou->getDn()) {
                $dn = DistinguishedName::make($group->getParentDn());
                if ($app_name = $this->appIdByRole($group->roleName())) {
                    $this->roles[$app_name][] = $group->roleName();
                }
            }
        }

        return $this->roles;
    }

    public function appPermissions(AppInstance $app_instance)
    {
        // A shared app's centralized instance keeps its groups under the shared app's name
        $app_dn = Dn::create($app_instance->organization, 'applications', LdapSupport::getAppInstanceID($app_instance));
        $permissions = LdapGroup::find($app_dn);

        if ($permissions) {
            if (count($permissions->descendants()->get()) > 0) {
                return $permissions->descendants()->get();
            } else {
                return $permissions;
            }
        }

        return null;
    }

    /**
     * The app's default user roles that have a group for this instance. Only given when asked for
     * (see User::addToDefaultUserGroups()): updateAppRoles() never falls back to them by itself.
     */
    public function defaultAppRoles(AppInstance $app_instance): array
    {
        $app_name = LdapSupport::getAppInstanceID($app_instance);
        $roles = [];

        foreach ($app_instance->version?->defaultUserRoles() ?? [] as $role) {
            $group = LdapGroup::find(Dn::create($app_instance->organization, 'applications', [$role->app_slug($app_instance), $app_name]));

            if ($group instanceof LdapGroup && $app_role = $group->appRole()) {
                $roles[] = $app_role;
            }
        }

        return $roles;
    }

    /**
     * Sets the user's roles on the app to exactly the ones given: an empty list takes all of them away.
     */
    public function updateAppRoles(AppInstance $app_instance, array $roles = [])
    {
        $app_roles = $app_instance->application->roles;

        foreach ($roles as $role) {
            $this->addAppRole($app_instance, $role);
        }

        // By id: comparing the models themselves also compares whatever relations each has loaded, so
        // a role that was given with its implied roles loaded (or as one of them) never matched the
        // fresh copy here, and was removed again straight after being added
        $role_ids = array_map(fn ($role) => $role->id, $roles);

        foreach ($app_roles as $role) {
            if (! in_array($role->id, $role_ids, true)) {
                $this->removeAppRole($app_instance, $role);
            }
        }
    }

    public function addAppRole(AppInstance $app_instance, AppRole $role)
    {
        $role_group = LdapSupport::getAppRoleGroup($app_instance, $role);

        if ($role_group && ! $this->ldapUser->groups()->exists($role_group)) {
            $this->ldapUser->groups()->attach($role_group);
            Arr::set($this->roles, $role->slug, $role_group->getDn());

            $this->addChange('add', $app_instance, $role);
        }

        $this->syncCentralAccessGroup($app_instance, granting: true);
        $this->trySyncOrgGroupFolder($app_instance, granting: true);
    }

    public function removeAppRole(AppInstance $app_instance, AppRole $role)
    {
        $role_group = LdapSupport::getAppRoleGroup($app_instance, $role);

        if ($role_group && $this->ldapUser->groups()->exists($role_group)) {
            $this->ldapUser->groups()->detach($role_group);
            Arr::set($this->roles, $role, $role_group->getDn());

            $this->addChange('remove', $app_instance, $role);
        }

        $this->syncCentralAccessGroup($app_instance, granting: false);
        $this->trySyncOrgGroupFolder($app_instance, granting: false);
    }

    // Shared Nextcloud only: keeps membership in the hub's central access
    // group (LdapSupport::centralAccessGroup() -- what LOGIN_FILTER/
    // USER_FILTER gate basic instance login on) in sync with this app
    // instance's own per-org role group. Granting a role always ensures
    // membership; revoking one only strips it once no role remains for this
    // app instance at all, so losing one of several roles doesn't lock the
    // user out of the whole shared instance.
    private function syncCentralAccessGroup(AppInstance $app_instance, bool $granting): void
    {
        if ($app_instance->application->slug !== 'nextcloud' || ! $hub = $app_instance->sharedPlanParent()) {
            return;
        }

        $central_group = LdapSupport::centralAccessGroup($hub);

        if ($granting) {
            if (! $this->ldapUser->groups()->exists($central_group)) {
                $this->ldapUser->groups()->attach($central_group);
            }

            return;
        }

        if (! $this->hasRolesOnSharedApp($app_instance, $hub) && $this->ldapUser->groups()->exists($central_group)) {
            $this->ldapUser->groups()->detach($central_group);
        }
    }

    // The LDAP change above is already made by the time this runs, and the
    // hub (or the user's Nextcloud account) may not be reachable yet -- so a
    // Nextcloud failure is reported rather than aborting the role grant. The
    // group/folder are created lazily, so the next grant retries.
    private function trySyncOrgGroupFolder(AppInstance $app_instance, bool $granting): void
    {
        try {
            $this->syncOrgGroupFolder($app_instance, $granting);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // Shared Nextcloud only: the actual per-org exclusivity boundary for the
    // org's one group folder. Deliberately not the LDAP groups above --
    // Nextcloud's LDAP group identity is UUID-based (ldapUuidGroupAttribute
    // auto), so the same-CN-per-org groups getAppRoleGroup() creates can't
    // be passed directly to the group folders API without risking an
    // unverified/incorrect id mapping. Uses a dedicated Nextcloud-native
    // group instead (Provisioning API, deterministic id), synced the same
    // way NextcloudExtensions/Users already manage group membership
    // elsewhere in this codebase. Folder + group are created lazily on the
    // first role grant (no other natural "child just registered" hook, since
    // Nextcloud has no per-child site-provisioning step). Revoking access
    // never deletes the folder or its data -- only group membership.
    private function syncOrgGroupFolder(AppInstance $app_instance, bool $granting): void
    {
        if ($app_instance->application->slug !== 'nextcloud' || ! $hub = $app_instance->sharedPlanParent()) {
            return;
        }

        $organization = $app_instance->organization;
        $group_id = 'org-'.$organization->slug;
        $username = $this->user->attribute('username');

        $nextcloud_user = new NextcloudUsers($hub);
        $nextcloud_user->find($username);

        if ($granting) {
            (new NextcloudGroups($hub))->ensure($group_id, $organization->name);

            $group_folder = new NextcloudGroupFolders($hub);
            $group_folder->findByName($organization->name);

            if (! $group_folder->exists()) {
                $additional_storage = new AdditionalStorageService($organization, 'group', $organization->name, $app_instance);
                $group_folder->add($organization->name, $additional_storage);
                $group_folder->addGroup($group_id);
            }

            $nextcloud_user->addToGroup($group_id);

            return;
        }

        if (! $this->hasRolesOnSharedApp($app_instance, $hub)) {
            $nextcloud_user->removeFromGroup($group_id);
        }
    }

    // Each instance keeps its own role groups, but the central access group and the org's group folder
    // are one per org on the shared app: they are only given up once none of the org's instances on
    // that shared app has a role for the user any more.
    private function hasRolesOnSharedApp(AppInstance $app_instance, AppInstance $hub): bool
    {
        $siblings = AppInstance::where('parent_id', $hub->id)
            ->where('organization_id', $app_instance->organization_id)
            ->get()
            ->push($app_instance)
            ->unique('id');

        foreach ($siblings as $sibling) {
            $app_name = LdapSupport::getAppInstanceID($sibling);

            if ($this->ldapUser->groups()->in(Dn::create($sibling->organization, 'applications', $app_name))->count() > 0) {
                return true;
            }
        }

        return false;
    }

    public function hasAppStandardAccess(AppInstance $app_instance)
    {
        $app_name = LdapSupport::getAppInstanceID($app_instance);

        // The access type of the app is whatever its roles give: standard when the user has one that does
        return $this->ldapUser->groups()->in(Dn::create($app_instance->organization, 'applications', $app_name))->get()
            ->contains(fn (LdapGroup $group) => $group->appRoleAccessType() === AccessType::STANDARD);
    }

    /*
     *
     * Misc Methods
     *
     */

    public function updateUserAccessType()
    {
        $type = 'none';
        // If user is org admin, automatically set as standard user
        if ($this->hasControlPanelAccess()) {
            $type = 'standard';
        } else {
            $roles = $this->ldapUser->groups()->in(Dn::create($this->organization, 'applications'))->get();
            foreach ($roles as $role) {
                if ($role->appRole()) {
                    if ($type != 'basic' && $role->appRoleAccessType()->value == 'minimal') {
                        $type = 'minimal';
                    } elseif ($role->appRoleAccessType()->value == 'basic') {
                        $type = 'basic';
                    } elseif ($role->appRoleAccessType()->value == 'standard') {
                        $type = 'standard';
                        break;
                    }
                }
            }
        }

        $this->ldapUser->setAttribute('employeeType', $type);
        $this->ldapUser->save();
    }

    /**
     * Control Panel Roles
     */
    public function hasControlPanelAccess()
    {
        return $this->ldapUser->groups()->exists(LdapSupport::orgAdminGroup());
    }

    public function addControlPanelAccess(?User &$user = null, ?Organization $organization = null, bool $verified = false)
    {
        $organization = ($organization?->is($this->organization) || $organization?->parent_organization_id === $this->organization->id) ? $organization : $this->organization;
        $guid = LdapSupport::guid($this->ldapUser->get());

        if ($user) {
            $user->guid = $guid;
            $user->save();
        } else {
            // If user trashed, restore
            $user = User::withTrashed()->where('guid', $guid)->orWhere('email', $this->ldapUser->getFirstAttribute('mail'))->first();
            if ($user && $user->trashed()) {
                $user->restore();
            }
            // If user doesn't exist in database, create user
            elseif (! $user) {
                $user = new User;
                $user->name = $this->ldapUser->getFirstAttribute('displayName');
                $user->email = $this->ldapUser->getFirstAttribute('mail');
                $user->guid = $guid;
                $user->username = $this->ldapUser->getFirstAttribute('cn');
                $user->first_name = $this->ldapUser->getFirstAttribute('givenName');
                $user->last_name = $this->ldapUser->getFirstAttribute('sn');
                $user->password = Hash::make(Str::random(32));
            }
        }
        if ($verified) {
            $user->email_verified_at = now();
        }
        $user->guid = $guid;
        $user->organization()->associate($organization);
        $user->is_allowed = true;
        $user->save();

        LdapSupport::orgAdminGroup()->members()->attach($this->ldapUser->get());

        // Update user type; used by plan settings to determine which users will add to the price
        $this->updateUserAccessType();

        $this->changes['added'][] = [
            'role' => [
                'id' => 'access',
                'label' => 'Access',
                'description' => 'Access',
                'role_group' => config('app.name'),
            ],
            'application' => config('app.name'),
        ];

        return $this;
    }

    public function removeControlPanelAccess()
    {
        $db_user = User::where('guid', LdapSupport::guid($this->ldapUser->get()))->delete();

        LdapSupport::orgAdminGroup()->members()->detach($this->ldapUser->get());

        // Update user type; used by plan settings to determine which users will add to the price
        $this->updateUserAccessType();

        $this->changes['removed'][] = [
            'role' => [
                'id' => 'access',
                'label' => 'Access',
                'description' => 'Access',
                'role_group' => config('app.name'),
            ],
            'application' => config('app.name'),
        ];

        return $this;
    }

    public function addBillingManagerAccess()
    {
        LdapSupport::billingManagersGroup($this->organization)->members()->attach($this->ldapUser->get());

        Arr::set($this->changes, 'access.control_panel', [
            'access' => true,
            'application' => config('app.name'),
        ]);

        return $this;
    }

    public function removeBillingManagerAccess()
    {
        LdapSupport::billingManagersGroup($this->organization)->members()->detach($this->ldapUser->get());

        Arr::set($this->changes, 'access.control_panel', [
            'access' => false,
            'application' => config('app.name'),
        ]);

        return $this;
    }

    public function hasControlPanelAdminAccess()
    {
        $admin = LdapGroup::find(Dn::create('server', 'controlPanelAccess', 'admin'));

        return $this->ldapUser->groups()->exists($admin);
    }

    public function addControlPanelAdminAccess(?User &$user = null)
    {
        $admin_group = Dn::create('server', 'controlPanelAccess', 'admin');

        // Only provision baseline control panel access if it isn't already
        // granted — re-running addControlPanelAccess() here without an
        // organization would reset a previously-scoped suborganization back
        // to the top-level org.
        if (! $this->hasControlPanelAccess()) {
            $this->addControlPanelAccess($user);
        }

        // Add user to admin group
        $admin_group = LdapGroup::find($admin_group);

        if ($admin_group instanceof LdapGroup) {
            $admin_group->members()->attach($this->ldapUser->get());
        }

        // Update user type; used by plan settings to determine which users will add to the price
        $this->updateUserAccessType();

        Arr::set($this->changes, 'access.control_panel_admin', [
            'access' => true,
            'application' => config('app.name').' '.__('labels.admin'),
        ]);
    }

    public function removeControlPanelAdminAccess()
    {
        $organization = LdapGroup::find(Dn::create('server', 'controlPanelAccess', 'admin'));
        if ($organization instanceof LdapGroup) {
            $organization->members()->detach($this->ldapUser->get());
        }

        // Update user type; used by plan settings to determine which users will add to the price
        $this->updateUserAccessType();

        Arr::set($this->changes, 'access.control_panel_admin', [
            'access' => false,
            'application' => config('app.name').' '.__('labels.admin'),
        ]);

        return $organization;
    }
}
