<?php

namespace App\Integrations\AccountManagers\Ldap;

use App\AppInstance;
use App\AppRole;
use App\Ldap\Actions\Dn;
use App\Ldap\LdapSupport;
use App\Ldap\Models\EmailUser;
use App\Ldap\Models\Group as LdapGroup;
use App\Ldap\Models\User as LdapUser;
use App\Mailbox;
use App\Organization;
use App\SuborgUser;
use App\Support\AccountManager\UserManager;
use App\UserRecoveryEmail;
use App\Support\Facades\FastCache;
use App\Support\Facades\Settings;
use App\User as DbUser;
use LdapRecord\Container;
use LdapRecord\Models\OpenLDAP\Entry;

/**
 * @mixin LdapUser
 */
class User extends UserManager
{
    private $permissions;

    public $organization;

    private $user;

    public function __construct(LdapUser|EmailUser $user)
    {
        $this->organization = $user->organization();
        if (is_a($user, EmailUser::class)) {
            $user = LdapUser::find($user->getDn());
        }

        $this->user = $user;
    }

    public function get()
    {
        return $this->user;
    }

    public function organization()
    {
        return $this->organization;
    }

    public function attribute(string $attribute, string $type = 'string')
    {
        $attribute = $this->mapKey($attribute);

        // Every value of the attribute for an array, otherwise only the first. The key is mapped
        // once, above: mapping an attribute name a second time finds no mapping for it.
        if ($type == 'array') {
            return $this->user->getAttribute($attribute) ?? [];
        }

        return $this->getFirstAttribute($attribute);
    }

    public function databaseUser()
    {
        return DbUser::where('guid', $this->authIdentifier())->first();
    }

    public function permissions()
    {
        return new Permissions($this);
    }

    public function isPassword(string $password)
    {
        $connection = Container::getDefaultConnection();

        return $connection->auth()->attempt($this->getDn(), $password);
    }

    // Gathers data about user directly from app
    public function allUserApps()
    {
        return $this->user->apps();
    }

    public function userAccessType()
    {
        $access_type = $this->getFirstAttribute('employeeType') ?? 'none';

        return $this->accessTypes($access_type);
    }

    public function appUserAccessType(AppInstance $app_instance)
    {
        $type = 'none';
        $app_name = LdapSupport::roleGroupApp($app_instance)->name;
        $app_dn = Dn::create($this->organization, 'applications', $app_name);

        // A group's application is found by the name in its DN, which for a centralized shared app's
        // instance (one with no site of its own) is the shared app's, not the instance's
        $group_app = LdapSupport::roleGroupApp($app_instance);

        $groups = $this->user->groups()->in($app_dn)->get();
        foreach ($groups as $group) {
            $app_role = $group->appRole();
            if ($app_role && $group->application()?->is($group_app)) {
                if (! in_array($type, ['standard', 'basic']) && $app_role->accessType(app: $app_instance)->value === 'minimal') {
                    $type = 'minimal';
                } elseif ($app_role->accessType(app: $app_instance)->value === 'basic') {
                    $type = 'basic';
                } elseif ($app_role->accessType(app: $app_instance)->value === 'standard') {
                    $type = 'standard';
                    break;
                }
            }
        }

        return $type;
    }

    public function isUserAccessType($type)
    {
        // userAccessType() is an AccessType, never the string: compare what it stands for
        return $this->userAccessType()->value === $type;
    }

    public function update(array $data)
    {
        foreach ($data as $key => $value) {
            $key = $this->mapKey($key);
            $this->user->setAttribute($key, $value);
        }
        $this->save();
    }

    public function canAccessApp(AppInstance $app_instance)
    {
        $permissions = $this->permissions()->appPermissions($app_instance);
        if (is_countable($permissions)) {
            foreach ($permissions as $permission) {
                if ($this->user->groups()->exists($permission)) {
                    return true;
                }
            }
        }

        return $this->user->groups()->exists($permissions);
    }

    public function listGroups()
    {
        $groups = $this->user->groups()->in(Dn::create($this->organization, 'groups'))->get();

        return $groups->map(function ($group) {
            return [
                'slug' => $group->getFirstAttribute('cn'),
                'name' => $group->getFirstAttribute('description'),
            ];
        });
    }

    /**
     * The group with this name the user may belong to: one of their own organization's or, for a user of a
     * suborganization, one of the parent's. The same name can exist in several organizations, so the tree
     * is not searched by name.
     */
    private function groupFor($groupid): ?LdapGroup
    {
        $organizations = array_filter([$this->organization, $this->organization?->parent_organization]);

        foreach ($organizations as $organization) {
            if ($group = (new Groups($organization))->findModel($groupid)) {
                return $group;
            }
        }

        return null;
    }

    public function addToGroup($groupid)
    {
        $group = $this->groupFor($groupid);

        if ($group instanceof LdapGroup) {
            if (! $this->user->groups()->exists($group)) {
                $this->user->groups()->attach($group);
            }

            return new Group($group);
        }

        return null;
    }

    public function removeFromGroup($groupid)
    {
        $group = $this->groupFor($groupid);

        if ($group instanceof LdapGroup) {
            if ($this->user->groups()->exists($group)) {
                $this->user->groups()->detach($group);
            }

            return new Group($group);
        }

        return null;
    }

    public function hasAppRole(AppInstance $app_instance, AppRole $role)
    {
        // The groups sit under the org of the instance asked about, but under the name of the shared
        // app it belongs to: a shared app's hub is usually in another org, so its org can't be used
        $role_app = LdapSupport::roleGroupApp($app_instance);
        $role_dn = Dn::create($app_instance->organization, 'applications', [$role->app_slug($role_app), $role_app->name]);

        return $this->user->groups()->exists($role_dn);
    }

    public function addToDefaultUserGroups(?iterable $appInstances = null)
    {
        foreach ($appInstances ?? $this->organization->app_instances as $app) {
            $permissions = $this->permissions();
            $permissions->updateAppRoles($app, $permissions->defaultAppRoles($app));
        }
    }

    private function removeFromAllGroups()
    {
        $organization = auth()->user()->organization;
        $applications = Entry::in(Dn::create($organization, 'applications'))->get();

        foreach ($applications as $groups) {
            $group = LdapGroup::find($groups);

            if ($group) {
                if ($this->user->groups()->exists($group)) {
                    $this->user->groups()->detach($group);
                }
            }
        }
    }

    public function updateOrganization(Organization $organization)
    {
        $username = $this->attribute('username');
        $suborg_user = SuborgUser::where('username', $username)->first();
        $previous = $suborg_user?->organization;

        if ($organization->parent_organization_id) {
            $suborg_user ??= new SuborgUser;
            $suborg_user->username = $username;
            $suborg_user->organization()->associate($organization);
            $suborg_user->save();
        } elseif ($suborg_user) {
            $suborg_user->delete();
        }

        $this->forgetCachedOrganization($username, [$previous, $organization, $organization->parent_organization]);
    }

    /**
     * The user's organization is cached per organization, so the entry has to go from each
     * organization that may have looked it up, not only the one that is active here.
     */
    private function forgetCachedOrganization(string $username, array $organizations): void
    {
        $key = $username.'_organization';

        FastCache::clear($key);
        foreach (array_filter($organizations) as $organization) {
            FastCache::clear($key, $organization);
        }
    }

    public function save()
    {
        $this->user->save();
    }

    public function delete()
    {
        if ($db_user = DbUser::where('guid', $this->user->getFirstAttribute('entryUUID'))->first()) {
            $db_user->forceDelete();
        }

        UserRecoveryEmail::where('username', $this->attribute('username'))->delete();
        Mailbox::where('username', $this->attribute('username'))->delete();

        $this->removeFromAllGroups();
        $this->user->delete();
    }

    public function mapKey($key)
    {

        $keys = [
            'first_name' => Settings::get('ldap_first_name', 'givenName'),
            'last_name' => Settings::get('ldap_last_name', 'sn'),
            'email' => Settings::get('ldap_email', 'mail'),
            'phone_number' => Settings::get('ldap_phone_number', 'telephoneNumber'),
            'username' => Settings::get('ldap_username', 'cn'),
            'personal_email' => Settings::get('ldap_personal_email', 'mail'),
            'name' => Settings::get('ldap_name', 'displayName'),
            'access_type' => Settings::get('ldap_access_type', 'employeeType'),
            'password' => Settings::get('ldap_password', 'userPassword'),
        ];

        return $keys[$key];
    }

    public function __get($property)
    {
        return $this->user->$property;
    }

    public function __call($method, $args)
    {
        return $this->user->$method(...$args);
    }
}
