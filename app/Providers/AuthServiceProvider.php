<?php

namespace App\Providers;

use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\Plan;
use App\Policies\TicketPolicy;
use App\Services\AppInstance\PendingAppChanges;
use App\Services\Application\ApplicationReadiness;
use App\Services\Organization\AppActivationContext;
use App\Services\Organization\UserAllowance;
use App\Services\SubscriptionService;
use App\Support\AccountManager\UserManager;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Application as AppFacade;
use App\Support\Facades\Billing;
use App\Support\Facades\Organization;
use App\Support\Facades\Subscription;
use App\Support\Facades\Tenancy;
use App\Ticket;
use App\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        Gate::policy(Ticket::class, TicketPolicy::class);

        /* Admin */
        Gate::define('admin', function (User $user, ?UserManager $other_user = null) {
            $user = $other_user ?? AccountManager::users()->find($user->username);

            return $user->permissions()->hasControlPanelAdminAccess()
                ? Response::allow()
                : Response::deny(__('admin.denied'));
        });

        /* Organization */

        Gate::define('login', function (User $user) {
            return $user->is_allowed;
        });

        Gate::define('active', function (User $user) {
            $organization = $user->organization;

            return ($organization->status !== 'deactivated' && $organization->plan)
                ? Response::allow()
                : Response::deny(__('organization.denied.subscription'));
        });

        Gate::define('view-organization', function (User $user, ?\App\Organization $organization = null) {
            return $organization && ($organization->is($user->organization) || ($organization->parent_organization && $organization->parent_organization->is($user->organization)))
                ? Response::allow()
                : Response::deny(__('organization.denied.exists'));
        });

        Gate::define('edit-organization', function (User $user, ?\App\Organization $organization) {
            return $organization && ($organization->is($user->organization) || ($organization->parent_organization && $organization->parent_organization->is($user->organization)))
                ? Response::allow()
                : Response::deny(__('organization.denied.exists'));
        });

        Gate::define('delete-organization', function (User $user, \App\Organization $organization) {
            // The one organization of a single-organization install is never deleted
            return $organization->status === 'deactivated' && ! Tenancy::isSingleOrganization($organization);
        });

        Gate::define('view-suborganizations', function (User $user) {
            return ! $user->organization->parent_organization
                && $user->organization->plan->setting('suborganizations.enabled')
                ? Response::allow()
                : Response::deny();
        });

        Gate::define('add-suborganization', function (User $user) {
            return ! $user->organization->parent_organization
                && $user->organization->status !== 'deactivated'
                && $user->organization->plan?->setting('suborganizations.enabled')
                ? Response::allow()
                : Response::deny();
        });

        /* Subscription */
        Gate::define('select-plan', function (User $user, \App\Organization $organization, Plan $plan) {
            $plans = (new SubscriptionService($organization))->all()->dryBaseChange($plan);
            $base_plan = $plans->base();

            // Checks plan to confirm that organization isn't going to be breaking any limits before changing
            if ($organization->status === 'deactivated') {
                return Response::deny(__('organization.plan.denied.unavailable'));
            } elseif ($plan->org_type != $organization->type || $plan->archive) {
                return Response::deny(__('organization.plan.denied.unavailable'));
            } elseif ($base_plan && $base_plan->isAnyMaxBroken()) {
                return Response::deny($base_plan->limitsMessage());
            } elseif ($organization->plan_id == $plan->id) {
                return Response::deny(__('organization.plan.denied.subscribed'));
            } else {
                return Response::allow();
            }
        });

        Gate::define('unsubscribe', function (User $user, \App\Organization $organization) {
            return ($user->organization->id === $organization->id
                || $user->organization->id === $organization->parent_organization?->id)
                && $organization->status === 'active'
                && ! Tenancy::isSingleOrganization($organization);
        });

        Gate::define('resubscribe', function (User $user, \App\Organization $organization) {
            return ($user->organization->id === $organization->id
                || $user->organization->id === $organization->parent_organization?->id)
                && $organization->status === 'deactivating'
                && ! Tenancy::isSingleOrganization($organization);
        });

        // The billing pages come from local state, not from the billing provider: its subscription is
        // only created by a queued task, and its history is worth keeping after payments stop
        Gate::define('has-billing-account', function (User $user) {
            // A single-organization install has nothing to bill
            return Tenancy::isMulti()
                && (Billing::isBillable()
                    || count(Subscription::all()->paidSubscriptions()) > 0
                    || Billing::hasBillingHistory())
                ? Response::allow()
                : Response::deny(__('organization.plan.denied.billing'));
        });

        /* APPS */
        // $target is the organization the app is for, which for a parent can be one of its suborganizations.
        // Without one, it is the user's own.
        Gate::define('select-app-plan', function (User $user, AppPlan $plan, ?\App\Organization $target = null) {
            $base_plan = $target ? (new SubscriptionService($target))->base() : Subscription::base();

            return $base_plan->appPlanSelectable($plan)
                ? Response::allow()
                : Response::deny(__('organization.plan.unavailable'));
        });

        Gate::define('update-to-plan', function (User $user, AppInstance $app_instance, AppPlan $plan) {
            $base_plan = Subscription::base();
            $app_plan = Subscription::appInstanceSubscription($app_instance, $plan);

            return $user->organization->status != 'deactivated'
                && $app_instance->belongsToOrganization($user->organization)
                && ! $app_plan->archive && $base_plan->appPlanEnabled($plan)
                && ! $app_plan->isAnyMaxBroken()
                ? Response::allow()
                : Response::deny(__('organization.plan.unavailable'));
        });

        Gate::define('add-additional-storage', function (User $user) {
            $organization = $user->organization;
            $base_plan = Subscription::base();

            return $organization->status != 'deactivated' && $organization->plan && ! $base_plan->isMax('storage');
        });

        Gate::define('add-additional-app-storage', function (User $user, UserManager $user_manager, AppInstance $app_instance) {
            $app_plan = Subscription::app_instance($app_instance);

            return $user->organization->status !== 'deactivated'
                && $app_instance->belongsToOrganization($user->organization)
                && $app_instance->plan && $app_plan->additionalStorageEnabled();
        });

        Gate::define('view-app', function (User $user, Application $app) {
            $organization = $user->organization;
            $base_plan = Subscription::base();

            return $base_plan->appEnabled($app);
        });

        /* APPS */
        // Only an admin installs, removes or brings back apps in a single-organization install
        $admin_only_in_single = fn (User $user) => ! Tenancy::isSingleOrganization($user->organization) || Gate::allows('admin');

        // What an app needs before it can be activated depends on the plan it is activated on. Without a
        // plan (the app's own page, which lists them all) the app can be activated if any plan can be.
        // $target is the organization the app is for: the user's own, or for a parent one of its suborganizations.
        // What limits apply, who may do it and who pays are worked out from it (see AppActivationContext).
        Gate::define('activate-app', function (User $user, Application $app, ?AppPlan $plan = null, ?\App\Organization $target = null) use ($admin_only_in_single) {
            $context = new AppActivationContext($user, $target ?? $user->organization);
            $organization = $context->target;

            if (! $admin_only_in_single($user)) {
                return Response::deny(__('organization.app.denied.admin_only'), 'admin_required');
            }

            // A single-organization install lists every app, ready or not
            if (Tenancy::isSingleOrganization($organization) && ! (new ApplicationReadiness($app))->isReady()) {
                return Response::deny(__('organization.app.denied.not_ready'), 'app_not_ready');
            }

            $authorized = $context->authorize();
            if ($authorized->denied()) {
                return $authorized;
            }

            // The target's own plan decides what it may have, whoever is billed for it
            $subscription = new SubscriptionService($organization);
            $base_plan = $context->basePlan();

            $plans_with_higher_app_limit = $subscription->isAppLimitReached($app);

            $plan_denials = ($plan ? collect([$plan]) : AppFacade::availablePlans($app, $organization))
                ->map(function (AppPlan $candidate) use ($organization) {
                    // A plan whose version group has no enabled version has nothing to install
                    if (! $candidate->activeVersion()) {
                        return Response::deny(__('organization.app.denied.no_active_version', ['app' => $candidate->application->name]), 'no_active_version');
                    }

                    if ($candidate->parentApplication() && AppFacade::availableParents($candidate)->count() == 0) {
                        return Response::deny(__('organization.app.denied.no_parent_app', ['app' => $candidate->application->name, 'parent_app' => $candidate->parentApplication()->name]), 'missing_parent_app');
                    }

                    // A suborganization can use its parent's domains too
                    $has_domains = count($organization->main_domains()) > 0
                        || ($organization->parent_organization && count($organization->parent_organization->main_domains()) > 0);

                    if ($candidate->hasDomainOption(['subdomains', 'primary']) && ! $candidate->hasDomainOption(['base', 'parent']) && ! $has_domains) {
                        return Response::deny(__('organization.app.denied.primary_domain'));
                    }

                    return null;
                });
            $plan_denial = $plan_denials->isNotEmpty() && $plan_denials->every(fn ($denial) => $denial !== null) ? $plan_denials->first() : null;

            // If app limit hasn't been reached and there is no parent app or if there is a parent app, that it has been installed
            if ($base_plan->isMaxApps($app)) {
                $limit_denial = $plans_with_higher_app_limit
                    ? Response::deny(__('organization.app.denied.plan_limit', ['max' => $base_plan->appMax($app)]), 'plan_limit_reached')
                    : Response::deny(__('organization.app.denied.limit'), 'limit_reached');

                // Without an organization in mind, the user's own reaching its limit only blocks them when
                // none of its suborganizations can take the app either
                $another_can = ! $target && AppActivationContext::organizationsFor($user)
                    ->reject(fn ($candidate) => $candidate->is($organization))
                    ->contains(fn ($candidate) => Gate::forUser($user)->allows('activate-app', [$app, $plan, $candidate]));

                return $another_can ? Response::allow() : $limit_denial;
            } elseif ($plan_denial) {
                return $plan_denial;
            }

            return $organization->status !== 'deactivated' && $app->versions()->where('status', 'active')->first() && $base_plan->appEnabled($app)
                ? Response::allow()
                : Response::deny(__('organization.app.denied.activation', ['app' => $app->name]));
        });

        Gate::define('customize-app', function (User $user, AppInstance $app_instance) {
            $customizations = AppFacade::instance($app_instance)->customizations();

            // Check if app is installed before allowing user to customize it
            return ($user->organization->status !== 'deactivated'
                && $app_instance->belongsToOrganization($user->organization)
                && $app_instance->status === 'active'
                && count($customizations) > 0)
                ? Response::allow()
                : Response::deny(__('organization.app.denied.activated'));
        });

        Gate::define('edit-app', function (User $user, AppInstance $app_instance) {
            return $user->organization->status !== 'deactivated'
                && ! in_array($app_instance->status, ['activating', 'deactivating', 'deactivated'])
                && $app_instance->belongsToOrganization($user->organization)
                ? Response::allow()
                : Response::deny(__('organization.app.denied.inactive'));
        });

        Gate::define('change-app-plan', function (User $user, AppInstance $app_instance) {
            $plan = Subscription::app_instance($app_instance);

            // The plan can be changed whatever state the app is in (as long as it isn't going away): what the
            // change does to the app itself waits until the app is active (see PendingAppChanges)
            return $user->organization->status === 'active'
                && in_array($app_instance->status, ['active', ...PendingAppChanges::DEFERRING_STATUSES], true)
                && count($plan->allAvailable()) > 1
                && $app_instance->belongsToOrganization($user->organization)
                ? Response::allow()
                : Response::deny(__('organization.plan.denied.change'));
        });

        Gate::define('deactivate-app', function (User $user, AppInstance $app_instance) use ($admin_only_in_single) {
            return $admin_only_in_single($user)
                && $user->organization->status === 'active'
                && $app_instance->status === 'active'
                && $app_instance->belongsToOrganization($user->organization)
                ? Response::allow()
                : Response::deny(__('organization.app.denied.deactivation', ['app' => $app_instance->label]));
        });

        Gate::define('reactivate-app', function (User $user, AppInstance $app_instance) use ($admin_only_in_single) {
            return $admin_only_in_single($user)
                && $user->organization->status === 'active'
                && $app_instance->status === 'deactivating'
                && $app_instance->belongsToOrganization($user->organization)
                ? Response::allow()
                : Response::deny(__('organization.app.denied.reactivation', ['app' => $app_instance->label]));
        });

        /* USERS */
        Gate::define('view-user', function (User $user, ?UserManager $select_user = null) {
            $select_user_org = $select_user?->organization();

            return $select_user &&
                ($select_user->organization()?->id === $user->organization->id
                || $select_user->organization()?->parent_organization_id === $user->organization->id)
                ? Response::allow()
                : Response::deny(__('organization.user.denied.exists'));
        });

        Gate::define('add-user', fn (User $user) => (new UserAllowance($user->organization, Subscription::base()))->check());

        Gate::define('edit-user', function (User $user, ?UserManager $user_manager = null) {
            if (! $user_manager) {
                return Response::deny(__('organization.user.denied.exists'));
            }

            $belongs_to_organization = $user_manager->organization()?->id === $user->organization->id
                || $user_manager->organization()?->parent_organization_id === $user->organization->id;

            return ($belongs_to_organization && $user->organization->status != 'deactivated')
                ? Response::allow()
                : Response::deny(__('organization.user.denied.edit', ['name' => $user_manager->attribute('name')]));
        });

        Gate::define('delete-user', function (User $user, ?UserManager $user_manager = null) {
            if (! $user_manager) {
                return Response::deny(__('organization.user.denied.exists'));
            }

            $belongs_to_organization = $user_manager->organization()?->id === $user->organization->id
                || $user_manager->organization()?->parent_organization_id === $user->organization->id;

            if (! $belongs_to_organization) {
                return Response::deny(__('organization.user.denied.exists'));
            }

            if ($user->username === $user_manager->attribute('username')) {
                return Response::deny(__('organization.user.denied.delete_self'));
            }

            return (! $user_manager->permissions()->hasControlPanelAdminAccess())
                ? Response::allow()
                : Response::deny(__('organization.user.denied.delete_admin', ['name' => $user_manager->attribute('name')]));
        });

        Gate::define('add-app-user', function (User $user, AppInstance $app_instance) {
            $organization = $user->organization;

            if ($plan = $app_instance->plan) {
                $plan = Subscription::app_instance($app_instance);
            }

            return $organization->status !== 'deactivated'
                && $app_instance->belongsToOrganization($user->organization)
                && $plan && ! $plan->isMax('standard');
        });

        Gate::define('update-standard-user', function (User $user, UserManager $user_manager) {
            $plan = Subscription::base();

            return $user->organization->status !== 'deactivated'
                && $plan
                && (! $plan->isMax('standard') || $user_manager->userAccessType() === 'standard');
        });

        Gate::define('update-basic-user', function (User $user, UserManager $user_manager) {
            $plan = Subscription::base();

            return $user->organization->status !== 'deactivated'
                && $plan
                && (! $plan->isMax('basic') || $user_manager->userAccessType() === 'basic');
        });

        Gate::define('update-app-standard-user', function (User $user, UserManager $user_manager, AppInstance $app_instance) {
            if ($plan = $app_instance->plan) {
                $plan = Subscription::app_instance($app_instance);
            }

            return $user->organization->status !== 'deactivated'
                && $app_instance->belongsToOrganization($user->organization)
                && $plan
                && (! $plan->isMax('standard')
                    || ($user_manager->appUserAccessType($app_instance) === 'standard')
                );
        });

        Gate::define('update-app-basic-user', function (User $user, UserManager $user_manager, AppInstance $app_instance) {
            if ($plan = $app_instance->plan) {
                $plan = Subscription::app_instance($app_instance); // TODO Need to remove refresh, without it, there are problems with Pest testing
            }

            return $user->organization->status !== 'deactivated'
                && $app_instance->belongsToOrganization($user->organization)
                && $plan
                && $plan->isBasicUsersEnabled()
                && (! $plan->isMax('basic')
                    || $user_manager->appUserAccessType($app_instance) == 'basic'
                );
        });
    }
}
