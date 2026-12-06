<?php

namespace App\Services;

use App\AppChart;
use App\AppInstance;
use App\Application;
use App\AppPlan;
use App\AppRole;
use App\AppVersion;
use App\Enums\ApplicationSource;
use App\Integrations\Applications\AppProfile;
use App\Integrations\Applications\CiviCRMStandalone\CiviCRMStandaloneProfile;
use App\Integrations\Applications\GenericAppProfile;
use App\Integrations\Applications\HelmForge\HelmForgeProfile;
use App\Integrations\Applications\Nextcloud\NextcloudProfile;
use App\Integrations\Applications\Wordpress\WordpressProfile;
use App\Organization;
use App\OrgSubdomain;
use App\Services\Application\AppPlanService;
use App\Support\Facades\Organization as OrganizationFacade;
use App\Support\Facades\Subscription;
use App\Support\InstanceSettings\ConfigurationDefinition;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class ApplicationService
{
    // $plans, $activated_apps and $instances memoize data for whichever
    // organization/job is current. This class is bound as scoped() (see
    // ActionServiceProvider), not singleton, so that memoized state does not
    // survive past the current request/job under FrankenPHP or Octane.
    public $plans = [];

    private $applications = [];

    private $activated_apps;

    private $instances = [];

    // The instances of an app each organization has, by organization id and app slug
    private $organization_instances = [];

    // Profiles of HelmForge apps by slug (false = looked up, not a HelmForge app)
    private $helmforge_profiles = [];

    // Whether an app has charts besides its default one, by application id
    private $extra_charts = [];

    // Profiles of charts that are deployed differently from their app, by chart id
    private $chart_profiles = [];

    public function __construct()
    {
        // Picks up profiles modules registered via their (one-time, boot-time)
        // service providers -- see AppProfileRegistry for why this can't just
        // rely on those boot() calls registering directly on this instance.
        // Must run before the built-in registrations below, so an
        // already-mutated profile (e.g. Nextcloud with module-contributed
        // sidecars/features) from a previous scoped instance isn't clobbered
        // by a fresh bare one.
        foreach (app(AppProfileRegistry::class)->all() as $profile) {
            $this->register($profile);
        }

        $this->register(new GenericAppProfile);
        $this->register(new NextcloudProfile);
        $this->register(new WordpressProfile);
        $this->register(new CiviCRMStandaloneProfile);
    }

    public function isRegistered(string $app)
    {
        return array_key_exists($app, $this->applications);
    }

    public function register(AppProfile $profile)
    {
        $name = $profile->name();

        if (! $this->isRegistered($name)) {
            $this->applications[$name] = $profile;

            // Only write through when this is actually new to this instance --
            // otherwise a fresh bare profile constructed here (e.g. `new
            // NextcloudProfile` above) would clobber the already-mutated one
            // the replay loop just restored from the registry.
            app(AppProfileRegistry::class)->register($profile);
        }
    }

    // Apps with a registered profile (built-in or from a plugin module) always
    // use it. Everything else is deployed through the channel of its source.
    public function profile(Application|string $app)
    {
        $model = is_a($app, Application::class) ? $app : null;
        $slug = $model ? $model->slug : $app;

        if ($profile = Arr::get($this->applications, $slug)) {
            return $profile;
        }

        return $this->helmForgeProfile($slug, $model) ?? Arr::get($this->applications, 'generic');
    }

    /**
     * The profile an install, a plan or a chart is deployed and configured with.
     * An app's default chart has the app's own (see profile()); another chart
     * can be deployed differently, like HelmForge's chart of an app that has a
     * hand-written profile.
     */
    public function profileFor(AppInstance|AppPlan|AppChart $subject)
    {
        $application = $subject->application;

        // Most apps have one chart, which is the app's own profile
        if (! $this->hasExtraCharts($application)) {
            return $this->profile($application);
        }

        $chart = $subject instanceof AppChart ? $subject : $this->chartFor($subject);

        // The subject's application is the chart's, already loaded
        if ($chart && $chart->application_id === $application->id && ! $chart->relationLoaded('application')) {
            $chart->setRelation('application', $application);
        }

        return $chart ? $this->profileForChart($chart) : $this->profile($application);
    }

    public function profileForChart(AppChart $chart)
    {
        $application = $chart->application;

        // Only a catalog chart added to an app that is deployed another way has a profile of its own
        if ($chart->is_default || $chart->source !== ApplicationSource::HelmForge || ! $chart->catalog) {
            return $this->profile($application);
        }

        return $this->chart_profiles[$chart->id] ??= new HelmForgeProfile($application, $chart);
    }

    /**
     * The chart an install or a plan is deployed from, when it is not just the
     * default: the one of the version the install runs, else of the group its plan picked.
     */
    public function chartFor(AppInstance|AppPlan $subject): ?AppChart
    {
        if ($subject instanceof AppPlan) {
            return $subject->selectedVersionGroup?->chart;
        }

        return $subject->version?->chart() ?? $subject->plan?->selectedVersionGroup?->chart;
    }

    private function hasExtraCharts(Application $application): bool
    {
        return $this->extra_charts[$application->id] ??= $application->charts()->where('is_default', false)->exists();
    }

    /**
     * Forgets what was worked out about the charts of an app, once they change.
     */
    public function forgetCharts(int $application_id): void
    {
        unset($this->extra_charts[$application_id]);
        $this->chart_profiles = [];
    }

    // Apps imported from HelmForge have no registered profile; theirs is built
    // from the data stored on the application when it was synced.
    private function helmForgeProfile(string $slug, ?Application $model): ?HelmForgeProfile
    {
        if (! array_key_exists($slug, $this->helmforge_profiles)) {
            $model ??= Application::where('slug', $slug)->first();

            $this->helmforge_profiles[$slug] = $model?->isHelmForge() ? new HelmForgeProfile($model) : false;
        }

        return $this->helmforge_profiles[$slug] ?: null;
    }

    public function roles(Application|string $app)
    {
        $app = is_string($app) ? Application::where('slug', $app)->with('roles')->first() : $app;
        $app_name = $app->slug;
        $app_roles = [];

        foreach ($app->roles as $role) {
            $app_roles[] = $role->slug;
        }

        $roles = [];
        $num = 0;

        if ($this->profile($app)?->roles()) {
            $role_groups = $this->profile($app)->roleGroups();

            foreach ($role_groups as $group_slug => $group_info) {
                Arr::pull($roles, "$group_slug.roles");
                foreach ($group_info['roles'] as $role_name) {
                    $role_info = $this->profile($app_name)->role($role_name);
                    Arr::set($roles, "$group_slug.roles.$role_name", $role_info);
                    if ($role_info && ! in_array($role_info['id'], $app_roles)) {
                        $app_role = new AppRole;
                        $app_role->application_id = $app->id;
                        $app_role->name = $role_info['label'];
                        $app_role->label = $role_info['label'];
                        $app_role->access_type = Arr::get($role_info, 'access_type', 'minimal');
                        $app_role->slug = $role_info['id'];
                        $app_role->category = $group_info['label'];
                        $app_role->description = Arr::get($role_info, 'description', '');
                        $app_role->ignore_role = false;
                        $app_role->required_features = [];
                        $app_role->status = 'enabled';
                        $app_role->save();
                    }
                }
            }
        }

        return $roles;
    }

    public function configurations(Application $app, ?AppPlan $plan = null, $raw = false)
    {
        $options = ($plan ? $this->profileFor($plan) : $this->profile($app->slug))->configurations();
        $configs = [];

        if (count($options) > 0) {
            foreach ($options as $name => $option) {
                // What a definition leaves out (a label, a group) is filled in the same way for every app
                $option = $options[$name] = ConfigurationDefinition::normalize((string) $name, (array) $option);

                if ($plan) {
                    // The default only applies until the plan has saved a value. A saved blank is
                    // intentional, so it must not be replaced by the default again.
                    $hasSavedValue = Arr::has($plan->settings ?? [], "configurations.$name");

                    if ($raw && $option['type'] == 'json') {
                        $options[$name]['value'] = json_encode($plan->setting("configurations.$name") ?? $option['default'] ?? []);
                    } elseif ($raw && $option['type'] == 'password') {
                        $options[$name]['value'] = '';
                    } elseif ($hasSavedValue) {
                        $options[$name]['value'] = $plan->setting("configurations.$name");
                    } else {
                        $options[$name]['value'] = $option['default'] ?? null;
                    }
                }
            }
        }

        return $options;
    }

    public function personalizedConfigurations(Application $app, AppPlan $plan)
    {
        return collect($this->configurations($app, $plan, true))->filter(function ($config) {
            return Arr::get($config, 'personalized', false);
        })->map(function ($config) {
            $config['label'] = Str::headline($config['name']);

            return $config;
        });
    }

    public function validateConfigurations(Application $app, $personalized = false, ?AppPlan $plan = null)
    {
        $options = ($plan ? $this->profileFor($plan) : $this->profile($app))->configurations();
        $validations = [];

        foreach ($options as $name => $option) {
            if (! $personalized || Arr::get($option, 'personalized', false)) {
                $rules = Arr::get($option, 'validations', '');

                if ($option['type'] === 'yaml') {
                    $rules = $this->ensureArrayRule($rules);
                }

                $validations["configurations.$name"] = $rules;
            }
        }

        return $validations;
    }

    private function ensureArrayRule($rules)
    {
        $rules = is_array($rules) ? $rules : array_filter(explode('|', $rules));

        if (! in_array('array', $rules)) {
            $rules[] = 'array';
        }

        return $rules;
    }

    public function processConfigurations(Application $app, AppPlan $plan, $configs)
    {
        $options = $this->profileFor($plan)->configurations();

        foreach ($options as $name => $option) {
            if (Arr::has($configs, $name)) {
                switch ($option['type']) {
                    case 'int':
                        $configs[$name] = (int) $configs[$name];
                        break;
                    case 'bool':
                        $configs[$name] = in_array($configs[$name], [true, 1, '1', 'on']);
                        break;
                    case 'json':
                        $configs[$name] = json_decode(str_replace(["\n", "\t", "\r"], '', $configs[$name]));
                        break;
                    case 'password':
                        if (Arr::get($configs, $name, null)) {
                            try {
                                Crypt::decryptString($configs[$name]);
                            } catch (DecryptException $e) {
                                $configs[$name] = Crypt::encryptString($configs[$name]);
                            }
                        } else {
                            $configs[$name] = $plan->setting("configurations.$name");
                        }
                        break;
                    default:
                }
            } else {
                $configs[$name] = $option['default'];
            }
        }

        return $configs;
    }

    public function persistentConfigurations(Application $app, AppPlan $plan)
    {
        $configs = [];

        foreach ($this->configurations($app, $plan) as $name => $option) {
            if (Arr::get($option, 'persistent', false)) {
                $configs[$name] = $option['value'];
            }
        }

        return $configs;
    }

    /**
     * Gives an instance that was made before its plan was configured (a shared
     * app, which is added first and activated once its plan is set up) fresh
     * settings: whatever it held is dropped, and it takes the plan's persistent
     * configurations as they are now. Not for one that is already deployed:
     * persistent means they stay as they were when it was activated.
     */
    public function resetSettings(AppInstance $app_instance): void
    {
        $app_instance->settings = null;
        $app_instance->updateSetting('configurations', $this->persistentConfigurations($app_instance->application, $app_instance->plan));
    }

    public function all()
    {
        $db_applications = Application::with('roles')->get();
        $app_list = [];
        foreach ($db_applications as $app) {
            $app_list[] = $app->slug;
            $role_groups = $this->roles($app);
        }

        foreach ($this->applications as $application) {
            if (! in_array($application->name(), $app_list)) {
                $db_apps = $this->initialize($application->name());
            }
        }

        return $db_applications = Application::with('roles')->get();
    }

    public function instances(Organization $organization, $app_name)
    {
        // Kept per organization: what one organization has is not what another is counted as having
        $applications = Application::with(['instances' => function ($query) use ($organization) {
            $query->where('organization_id', $organization->id);
        }])->where('slug', $app_name)->first();

        foreach ($applications->instances as $app_instance) {
            $this->organization_instances[$organization->id][$app_name][$app_instance->id] = $app_instance;
        }

        return $this->organization_instances[$organization->id][$app_name] ?? [];
    }

    public function runJob(AppInstance $app_instance, string $job_name)
    {
        $job_class = $this->profileFor($app_instance)->jobs();
        $job_command = Str::camel($job_name);

        if ($job_class && class_exists($job_class) && method_exists($job_class, $job_command)) {
            // For a shared-app child, the Job has to run against the hub's own
            // release (same namespace/cluster as the shared bench), not the
            // child's own organization -- the child may not even have a web
            // release of its own.
            $target = $app_instance->sharedPlanParent() ?? $app_instance;
            $job = new $job_class($app_instance->organization, $app_instance);

            return $this->instance($target)->connect('web')->runJob($job->$job_command());
        }

        return null;
    }

    public function get(Application|string $app)
    {
        if (is_a($app, Application::class)) {
            $app = $app->slug;
        }

        return Arr::get($this->applications, $app);
    }

    public function initialize(string $app_name)
    {
        if (Arr::has($this->applications, $app_name)) {
            $application = new Application;
            $application->slug = $app_name;
            $application->source = ApplicationSource::Profile;
            $application->name = Str::headline($app_name);
            $application->short_description = '';
            $application->description = '';
            $application->enabled = false;
            $application->save();

            $this->provisionDefaults($application);

            return $application;
        }
    }

    /**
     * Gives an app that is set up for the first time what it needs to be usable:
     * the version its profile recommends, as the active (default) one, and a
     * default plan with the profile's default configuration. Profiles that
     * recommend no version get neither, and are set up by hand as before.
     *
     * Whether the app is then switched on is not decided here: it follows its
     * readiness (see ReadinessObserver), so it comes on by itself once it has a
     * server to run on.
     */
    private function provisionDefaults(Application $application): void
    {
        $recommendations = $this->profile($application->slug)->recommendations();
        $version_name = Arr::get($recommendations, 'image_version');

        if (! $version_name) {
            return;
        }

        // The chart is the app's, so it comes first and the version joins its default group
        AppChart::createDefaultFor($application, null, $this->profile($application->slug)->recommendedChart());

        $version = new AppVersion;
        $version->application_id = $application->id;
        $version->name = $version_name;
        $version->status = 'active';
        $version->admin_path = Arr::get($recommendations, 'admin_path');
        $version->roles = [];
        $version->settings = $this->profile($application->slug)->recommendedVersionSettings();
        $version->save();
        $version->addRecommendedImages($recommendations);

        $plan = new AppPlan;
        $plan->application_id = $application->id;
        $plan->name = __('admin.applications.plans.first_plan_name');
        $plan->description = __('admin.applications.plans.first_plan_description');
        $plan->features = [];
        $plan->display_order = (int) AppPlan::max('display_order') + 1;
        $plan->is_default = true;
        $plan->settings = [
            'server_type' => 'separate',
            'base' => [],
            'standard' => [],
            'basic' => [],
            'storage' => [],
            'application' => [],
            'configurations' => $this->defaultConfigurations($application),
        ];
        $plan->save();
    }

    /**
     * The profile's configurations at their default values. Passwords have no
     * default worth storing: they are set by the admin.
     *
     * @return array<string, mixed>
     */
    private function defaultConfigurations(Application $application): array
    {
        $configs = [];

        foreach ($this->profile($application->slug)->configurations() as $name => $option) {
            if (Arr::get($option, 'type') !== 'password' && array_key_exists('default', $option)) {
                $configs[$name] = $option['default'];
            }
        }

        return $configs;
    }

    public function activate(Organization $organization, Application $application, AppVersion $version, AppPlan $plan, ?AppInstance $parent_app = null, ?string $label = null, ?OrgSubdomain $domain = null, bool $with_configurations = true)
    {
        $app_instance = new AppInstance;
        $app_instance->name = $application->slug.'-'.Str::lower(Str::random(5));
        $app_instance->label = $label ?? $application->name;
        $app_instance->organization_id = $organization->id;
        $app_instance->application_id = $application->id;
        $app_instance->version_id = $version->id;
        $app_instance->status = 'activating';
        $app_instance->api_password = Crypt::encrypt(Str::random(15));
        $app_instance->db_password = Str::random(32);
        $app_instance->plan_id = $plan->id;

        if ($plan->setting('expires_after') > 0) {
            $app_instance->deactivate_at = now()->addDays($plan->setting('expires_after'));
        }

        if ($plan->setting('trial_for') > 0) {
            $app_instance->trial_ends_at = now()->addDays($plan->setting('trial_for'));
        }

        if ($parent_app) {
            $app_instance->parent()->associate($parent_app);
        }
        // A shared app that is only being registered takes them when it is activated
        if ($with_configurations) {
            $app_instance->updateSetting('configurations', $this->persistentConfigurations($application, $plan));
        }

        if ($domain) {
            $app_instance->primary_domain()->associate($domain);

            $domain->app_instance()->associate($app_instance);
            // A subdomain made for the activation (Discover) has no app yet, so it is 'none'. Once an app
            // owns it, it has to be an 'app' subdomain or it can't be picked for that app again later.
            if ($domain->type === 'none') {
                $domain->type = 'app';
            }
            $domain->save();
        }
        $app_instance->save();

        $this->activated_apps[$application->slug] = $app_instance;

        return new AppInstanceService($app_instance);
    }

    public function instance(AppInstance $app_instance)
    {
        $app_id = $app_instance->id;
        if (! array_key_exists($app_id, $this->instances) || ! is_a($this->instances[$app_id], AppInstanceService::class)) {
            $this->instances[$app_id] = new AppInstanceService($app_instance);
        }

        return $this->instances[$app_id];
    }

    // Needed here instead of AppInstanceService because some parent apps needed before app is activated
    public function availableParents(AppPlan $plan)
    {
        $organization = Organization::account();
        $collection = collect();

        if ($parent_app = $plan->parentApplication()) {
            $collection = $parent_app->instances()->where('organization_id', $organization->id)->doesntHave('children')->get();

            foreach ($organization->suborganizations as $sub) {
                $apps = $parent_app->instances()->where('organization_id', $sub->id)->doesntHave('children')->get();
                if (count($apps) > 0) {
                    $collection = $collection->merge($apps);
                }
            }
        }

        return $collection;
    }

    public function features($app_slug, ?AppInstance $app_instance = null)
    {
        $features = [];

        $profile = $app_instance ? $this->profileFor($app_instance) : $this->profile($app_slug);

        foreach ($profile->features() as $name => $feature) {
            if ($app_instance) {
                $features[$name] = new $feature($app_instance);
            } else {
                $features[$name] = new $feature;
            }
        }

        return collect($features);
    }

    /**
     * The app plans the organization may pick from, which come from the organization's own plan: a
     * suborganization is not on its parent's.
     */
    public function availablePlans(Application $app, Organization $organization, bool $display_order = false)
    {
        $key = "{$organization->id}_{$app->slug}_".(int) $display_order;

        if (! array_key_exists($key, $this->plans)) {
            $base_plan = $organization->is(OrganizationFacade::account())
                ? Subscription::base()
                : (new SubscriptionService($organization))->base();

            $this->plans[$key] = $base_plan->appPlans($app, archived: false, display_order: $display_order);
        }

        return $this->plans[$key];
    }

    public function plan(AppPlan $plan)
    {
        return new AppPlanService($plan);
    }
}
