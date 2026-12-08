<?php

namespace App\Services;

use App\AppInstance;
use App\AppPlan;
use App\Events\Users\UserStorageUpdated;
use App\Organization;
use App\Plan;
use App\Services\AppInstance\AppInstancePlanService;
use App\Services\AppInstance\PendingAppChanges;
use App\Services\Organization\BasePlanService;
use App\Services\Organization\SingleTenantBasePlanService;
use App\Support\Facades\Application;
use App\Support\Facades\FastCache;
use App\Support\Facades\Organization as OrganizationFacade;
use App\Support\Facades\Tenancy;
use Illuminate\Support\Arr;

class SubscriptionService
{
    public $organization;

    public $plans = [];

    public function __construct(?Organization $organization = null)
    {
        $this->organization = $organization ?? OrganizationFacade::account();
    }

    public function all()
    {
        $subscription = $this;

        $this->plans = FastCache::retrieve('plans', function () use ($subscription) {
            $subscription->base();
            $subscription->appInstancePlans();

            return $subscription->plans;
        }, organization: $this->organization);

        return $this;
    }

    /**
     * The one organization of a single-organization install has no plan limits,
     * so it gets the unlimited base plan; everyone else gets the plan they pay for.
     */
    private function basePlan(Organization $organization, ?Plan $plan = null): BasePlanService
    {
        return Tenancy::isSingleOrganization($organization)
            ? new SingleTenantBasePlanService($organization, $plan)
            : new BasePlanService($organization, $plan);
    }

    public function access()
    {
        return $this;
    }

    public function base()
    {
        if (! array_key_exists('base', $this->plans)) {
            $this->plans['base'] = $this->basePlan($this->organization);
        }

        return $this->plans['base'];
    }

    public function app_instance(AppInstance $app_instance)
    {
        if (! array_key_exists($app_instance->id, $this->plans)) {
            $this->add($app_instance->id, $app_instance->plan, $app_instance);
        }

        return $this->plans[$app_instance->id];
    }

    /** Lets a plan ('base', or an app instance's id) be worked out again the next time it is asked for */
    public function forget(int|string $name): void
    {
        unset($this->plans[$name]);
    }

    public function get()
    {
        return $this->plans;
    }

    public function appInstancePlans()
    {
        $app_instances = $this->organization->app_instances()->with(['organization', 'plan'])->get();

        foreach ($app_instances as $app_instance) {
            if (! array_key_exists($app_instance->id, $this->plans)) {
                $this->add($app_instance->id, $app_instance->plan, $app_instance);
            }
        }

        // Derived from $this->plans, the only state that survives a FastCache hit in all()
        return collect($this->plans)
            ->filter(fn ($plan) => $plan instanceof AppInstancePlanService)
            ->values();
    }

    public function appInstanceSubscription(AppInstance $app_instance, AppPlan $plan)
    {
        return new AppInstancePlanService($plan, $app_instance);
    }

    public function add($name, $plan, $item)
    {
        if ($name == 'base') {
            $this->plans[$name] = $this->basePlan($item, $plan);
        } else {
            $app_instance_plan = new AppInstancePlanService($plan, $item);
            $this->plans[$name] = $app_instance_plan;
        }
    }

    public function dryBaseChange(Plan $plan)
    {
        $this->plans['base'] = $this->basePlan($this->organization, $plan);

        return $this;
    }

    public function dryAppChange(AppInstance $app_instance, AppPlan $plan)
    {
        $this->plans[$app_instance->id] = new AppInstancePlanService($plan, $app_instance);

        return $this;
    }

    public function updateBase(Plan $plan)
    {
        // Looked up by id because the loaded plan relation goes stale once plan_id is reassigned
        $previous_plan = $this->organization->plan_id ? Plan::find($this->organization->plan_id) : null;

        $this->organization->plan_id = $plan->id;
        $this->organization->save();

        $this->plans['base'] = $this->basePlan($this->organization, $plan);
        $this->updateAppInstancesFromBase($plan);

        $this->clearCachedPlanData();

        // Under a Packaged plan the package decides per-user storage, so a new package can change it for every app
        if ($plan->type === 'package' && $this->userStorageDiffers($previous_plan, $plan)) {
            UserStorageUpdated::dispatch($this->organization);
        }

        return $this;
    }

    /**
     * The menu, the cached subscription and the plan stats all depend on the plan, and the
     * menu hides or shows items by what the plan allows, so none of them may outlive a plan change.
     * Entries are tagged by the organization being viewed, which for a suborganization is its parent.
     */
    private function clearCachedPlanData(): void
    {
        FastCache::clear(organization: $this->organization);

        if ($this->organization->parent_organization) {
            FastCache::clear(organization: $this->organization->parent_organization);
        }
    }

    private function userStorageDiffers(?Plan $previous_plan, Plan $plan): bool
    {
        foreach (['standard', 'basic'] as $access_type) {
            if ($previous_plan?->setting("{$access_type}.storage") !== $plan->setting("{$access_type}.storage")) {
                return true;
            }
        }

        return false;
    }

    public function updateApp(AppPlan $plan, AppInstance $app_instance)
    {
        $previous_plan = $app_instance->plan;

        $app_instance->plan()->associate($plan);
        $app_instance->save();

        $this->plans[$app_instance->id] = new AppInstancePlanService($plan, $app_instance);

        // App plans can enable domains and email too, which shows or hides menu items
        $this->clearCachedPlanData();

        // A Packaged plan decides per-user storage itself, so swapping the app plan changes nothing
        if ($this->base()->get()?->type !== 'package'
            && $previous_plan
            && $previous_plan->setting('standard.storage') !== $plan->setting('standard.storage')
            // An app that can't answer now gets its users' storage updated once it is active again
            && ! app(PendingAppChanges::class)->defer($app_instance, ['storage' => true])) {
            UserStorageUpdated::dispatch($this->organization, app_instance: $app_instance);
        }

        return $this;
    }

    public function updateAppInstancesFromBase(Plan $plan)
    {
        foreach ($plan->app_plans as $name => $settings) {
            $plans = Arr::get($settings, 'plans');
            if (is_array($plans) && count($plans) === 1) {
                $app_plan_id = (int) $plans[0];
                $app_plan = AppPlan::find($app_plan_id);
                if ($app_plan) {
                    $app_instances = Application::instances($this->organization, $name);

                    foreach ($app_instances as $app_instance) {
                        $this->updateApp($app_plan, $app_instance);
                    }
                }
            }
        }

        return $this;
    }

    public function refresh()
    {
        $this->organization->refresh();
        $this->plans = [];

        // Scoped to this organization only: a global Cache::flush() here
        // would wipe every other tenant's cached plans/menus on what is
        // often a per-request authorization check (see Gate::define calls
        // in EmailServiceProvider/DomainServiceProvider).
        FastCache::clear(organization: $this->organization);

        $this->all();

        return $this;
    }

    public function paidSubscriptions()
    {
        $paid_plans = [];

        foreach ($this->plans as $name => $plan) {
            if ($plan?->payment_enabled && ! in_array($plan->model()->status, ['deactivating', 'deactivated', 'deleting'])) {
                $paid_plans[$name] = $plan;
            }
        }

        return $paid_plans;
    }

    public function compileAllSubscriptionInfo()
    {
        $data = [];

        foreach ($this->plans as $name => $plan) {
            if (count($plan->pricingOptions()) > 0) {
                $data[$name] = $plan->pricingOptions();
                $data[$name]['name'] = $plan->plan->name;
                $data[$name]['status'] = $plan->status();
            }
        }

        return $data;
    }

    public function compileAllStats()
    {
        $stats = [];

        foreach ($this->plans as $plan) {
            if (count($plan->stats()) > 0) {
                $stats[] = [
                    'name' => $plan->itemLabel(),
                    'stats' => $plan->stats(),
                    'notice' => $this->trialNotice($plan),
                ];
            }
        }

        return $stats;
    }

    public function compileCostStats()
    {
        $stats = [];

        foreach ($this->paidSubscriptions() as $plan) {
            if (count($plan->stats()) > 0) {
                $stats[] = [
                    'stats' => $plan->stats(),
                    'name' => $plan->itemLabel(),
                    'notice' => $this->trialNotice($plan),
                ];
            }
        }

        return $stats;
    }

    private function trialNotice($plan): ?string
    {
        return $plan instanceof AppInstancePlanService ? $plan->trialNotice() : null;
    }

    public function anyPending()
    {
        foreach ($this->plans as $plan) {
            if ($plan->status() == 'pending') {
                return true;
            }
        }

        return false;
    }

    public function isProrated()
    {
        return $this->base()->setting('base.prorated_enabled') === true;
    }

    public function domainsEnabled()
    {
        foreach ($this->plans as $plan) {
            if ($plan->domainsEnabled()) {
                return true;
            }
        }

        return false;
    }

    public function emailEnabled()
    {
        foreach ($this->plans as $plan) {
            if ($plan->emailEnabled()) {
                return true;
            }
        }

        return false;
    }

    public function totalPrice()
    {
        $total = 0;

        foreach ($this->paidSubscriptions() as $plan) {
            $total += $plan->totalPrice();
        }

        return $total;
    }

    public function clear()
    {
        $this->plans = [];

        return $this;
    }

    public function plansWithHigherAppLimit(\App\Application $app)
    {
        $current_limit = $this->base()->appMax($app);
        $plans = collect();

        foreach ($this->base()->allAvailable() as $plan) {
            if ($plan->appMax($app) > $current_limit) {
                $plans->push($plan);
            }
        }

        return $plans;
    }

    public function isAppLimitReached(\App\Application $app)
    {
        return $this->plansWithHigherAppLimit($app)->count() > 0;
    }
}
