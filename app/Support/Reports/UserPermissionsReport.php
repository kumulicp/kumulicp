<?php

namespace App\Support\Reports;

use App\AppInstance;
use App\AppRole;
use App\Enums\AccessType;
use App\Support\Email\UserEmails;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Organization;
use App\Support\Facades\Subscription;
use Illuminate\Support\Facades\Gate;

/**
 * Everyone in the organization and what each of them can do: their access to the control panel and,
 * for each app that is up, the roles they hold in it and the access type those roles come to.
 *
 * It is one pass over the apps' role groups rather than a question per person per app, so it costs
 * about the same for a hundred users as for ten. Filtering is left to the page: the whole report is
 * small (a few lines per person) and it is quicker to filter it where it is shown.
 */
class UserPermissionsReport
{
    /**
     * The id of the control panel among the apps, which are otherwise by instance id.
     */
    public const CONTROL_PANEL = 'control_panel';

    /**
     * Apps that are not (or no longer) there to have permissions in, as the permissions page counts them.
     */
    private const INACTIVE = ['deactivating', 'activating', 'deleting', 'deactivated'];

    /**
     * What an access type is worth next to another: a person with several roles has the highest.
     */
    private const RANK = ['minimal' => 1, 'basic' => 2, 'standard' => 3];

    /**
     * @return array{
     *     apps: array<int, array{id: int|string, name: string, slug: string|null}>,
     *     access_types: array<int, array{value: string, text: string}>,
     *     users: array<int, array{id: string, name: string, email: string|null, links: array{show: string}, entries: array<int, array{app: int|string, access_type: string|null, roles: array<int, string>}>}>
     * }
     */
    public function build(): array
    {
        $accounts = AccountManager::users();
        $users = $accounts->collect();
        $apps = Organization::apps()
            ->reject(fn (AppInstance $app) => in_array($app->status, self::INACTIVE, true))
            ->values();

        $usernames = $users->map(fn ($user) => (string) $user->attribute('username'))->all();
        $emails = UserEmails::lookup(
            $usernames,
            $users->mapWithKeys(fn ($user) => [(string) $user->attribute('username') => (string) $user->attribute('email')])->all(),
        );

        $entries = [];

        foreach ($apps as $app) {
            foreach ($this->appEntries($accounts->appRoleAssignments($app), $app) as $username => $entry) {
                $entries[$username][] = $entry;
            }
        }

        $viewer_is_admin = Gate::allows('admin');

        return [
            'apps' => $apps
                ->map(fn (AppInstance $app) => [
                    'id' => $app->id,
                    'name' => $app->label,
                    'slug' => $app->application?->slug,
                ])
                ->prepend([
                    'id' => self::CONTROL_PANEL,
                    'name' => __('organization.reports.user_permissions.control_panel'),
                    'slug' => null,
                ])
                ->values()
                ->all(),
            'access_types' => collect(Subscription::base()->availableAccessTypes())
                ->reject(fn (array $type) => $type['value'] === AccessType::NONE->value)
                ->values()
                ->all(),
            'users' => $users
                ->map(function ($user) use ($emails, $entries, $viewer_is_admin) {
                    $username = (string) $user->attribute('username');
                    $control_panel = $this->controlPanelEntry($user, $viewer_is_admin);

                    return [
                        'id' => $username,
                        'name' => (string) $user->attribute('name'),
                        'email' => $emails[$username]['org_email'] ?? $emails[$username]['personal_email'] ?? null,
                        'links' => ['show' => route('users.show', $username)],
                        'entries' => array_values(array_filter([
                            $control_panel,
                            ...($entries[strtolower($username)] ?? []),
                        ])),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * What each person holding roles on the app has there.
     *
     * @param  array<string, array<int, AppRole>>  $assignments  The roles each user holds, by lowercase username
     * @return array<string, array{app: int, access_type: string|null, roles: array<int, string>}>
     */
    private function appEntries(array $assignments, AppInstance $app): array
    {
        $access_types = [];
        $implied = [];
        $entries = [];

        foreach ($assignments as $username => $roles) {
            $roles = collect($roles)->unique('id')->values();

            // A role that is set to be ignored stands for the roles it implies, which come with it:
            // the person was given the one, so it is the one to show
            $hidden = [];
            $access_type = null;

            foreach ($roles as $role) {
                if ($role->ignore_role) {
                    $implied[$role->id] ??= $role->implied_roles->pluck('id')->all();
                    $hidden = array_merge($hidden, $implied[$role->id]);
                }

                $type = $access_types[$role->id] ??= $role->accessType(app: $app)->value;

                if ((self::RANK[$type] ?? 0) > (self::RANK[$access_type] ?? 0)) {
                    $access_type = $type;
                }
            }

            $entries[$username] = [
                'app' => $app->id,
                'access_type' => $access_type,
                'roles' => $roles
                    ->reject(fn (AppRole $role) => in_array($role->id, $hidden, true))
                    ->map(fn (AppRole $role) => (string) $role->name)
                    ->sort()
                    ->values()
                    ->all(),
            ];
        }

        return $entries;
    }

    /**
     * The person's way in to the control panel, or null for someone with none. Whether they are an
     * administrator of the whole service is only said to one who is one too, as on the permissions page.
     *
     * @return array{app: string, access_type: null, roles: array<int, string>}|null
     */
    private function controlPanelEntry(mixed $user, bool $viewer_is_admin): ?array
    {
        $permissions = $user->permissions();

        if (! $permissions->hasControlPanelAccess()) {
            return null;
        }

        $roles = [__('organization.reports.user_permissions.control_panel_access')];

        if ($viewer_is_admin && $permissions->hasControlPanelAdminAccess()) {
            $roles[] = __('organization.reports.user_permissions.control_panel_admin');
        }

        return [
            'app' => self::CONTROL_PANEL,
            'access_type' => null,
            'roles' => $roles,
        ];
    }
}
