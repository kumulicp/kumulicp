<?php

namespace App\Http\Controllers\Admin\Applications\Plans;

use App\Application;
use App\AppPlan;
use App\Http\Controllers\Controller;
use App\Organization;
use App\Server;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\Facades\Settings as SettingsFacade;
use App\Support\Facades\Tenancy;
use App\Support\InstanceSettings\ConfigurationDefinition;
use App\Support\InstanceSettings\FeatureSettings;
use App\Support\InstanceSettings\PlanChartSettings;
use App\Support\InstanceSettings\PlanSettingsForm;
use App\Support\InstanceSettings\PredefinedValues;
use App\Support\PlanHistory\PlanRevisions;
use App\Support\PlanWebServer;
use App\Support\SingleModePlan;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class BulkEdit extends Controller
{
    // What the page saves to the plans is kept in their history as a bulk edit, not as an edit of each
    public function callAction($method, $parameters)
    {
        return PlanRevisions::as(PlanRevisions::BULK_EDIT, fn () => parent::callAction($method, $parameters));
    }

    private function getPlans(Request $request, Application $app)
    {
        $plan_ids = $request->input('plans', []);

        return AppPlan::whereIn('id', $plan_ids)
            ->where('application_id', $app->id)
            ->where('archive', 0)
            ->get();
    }

    private function getAppData(Application $app): array
    {
        $profile = ApplicationFacade::profile($app);

        return [
            'id' => $app->id,
            'name' => $app->name,
            'slug' => $app->slug,
            'can' => [
                'sso' => $profile->isCompatible(['openid', 'oauth2', 'saml']),
                'shareable' => $profile->isCompatible(['shareable']),
                'additional_user_storage' => $profile->isCompatible('additional_user_storage'),
                'additional_storage' => $profile->isCompatible('additional_user_storage'),
            ],
        ];
    }

    private function getServerData(): array
    {
        $web_servers = Server::where('type', 'web')->get();
        $database_servers = Server::where('type', 'database')->get();
        $sso_servers = Server::where('type', 'sso')->get();

        return [
            'enabled_currencies' => json_decode(SettingsFacade::get('enabled_currencies', '["USD"]'), true) ?: ['USD'],
            'web_servers' => $web_servers->map(function ($s) {
                return ['value' => $s->id, 'text' => $s->name.' ('.$s->status.')'];
            }),
            'database_servers' => $database_servers->map(function ($s) {
                return ['value' => $s->id, 'text' => $s->name.' ('.$s->status.')'];
            }),
            'sso_servers' => $sso_servers->map(function ($s) {
                return ['value' => $s->id, 'text' => $s->name.' ('.$s->status.')'];
            }),
            'shared_apps' => Organization::where('type', 'shared')->first()?->app_instances->map(function ($a) {
                return ['id' => $a->id, 'name' => $a->label];
            }),
        ];
    }

    private function formatPlan(AppPlan $plan): array
    {
        $settings = $plan->publicSettings();
        $plan_features = ApplicationFacade::plan($plan)->features()->all();
        $settings['features'] = $plan_features;

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'is_default' => $plan->is_default,
            'features' => $plan->features ?? [],
            'description' => $plan->description,
            'payment_enabled' => $plan->payment_enabled,
            'admin_access' => $plan->setting('admin_access'),
            'domain_enabled' => $plan->domain_enabled,
            'domain_max' => $plan->domain_max,
            'web_server' => $plan->web_server ? $plan->web_server->id : null,
            'database_server' => $plan->database_server ? $plan->database_server->id : null,
            'sso_server' => $plan->sso_server ? $plan->sso_server->id : null,
            'shared_app' => $plan->shared_app_id,
            'settings' => $settings,
            'archived' => $plan->archive,
            'expires_after' => $plan->setting('expires_after'),
            'trial_for' => $plan->setting('trial_for'),
        ];
    }

    private function breadcrumbs(Application $app): array
    {
        return [
            ['url' => '/admin/apps', 'label' => __('admin.applications.apps')],
            ['label' => $app->name, 'url' => '/admin/apps/'.$app->slug],
            ['url' => '/admin/apps/'.$app->slug.'/plans', 'label' => __('admin.applications.plans.plans')],
            ['label' => __('admin.plans.bulkEdit')],
        ];
    }

    public function view(Request $request, Application $app)
    {
        $plans = $this->getPlans($request, $app);
        $features = ApplicationFacade::profile($app->slug)->features();
        $plan_ids = $plans->pluck('id')->toArray();

        $formatted_plans = $plans->map(function ($plan) {
            return $this->formatPlan($plan);
        })->values();

        $first_plan_configs = [];
        if ($plans->isNotEmpty()) {
            $configs = ApplicationFacade::configurations($app, $plans->first(), true);
            $additional_configs = $plans->first()->additionalConfigs();
            $first_plan_configs = array_merge($configs, $additional_configs);
        }

        return inertia()->render('Admin/Applications/Plans/BulkEdit/BulkEditView', array_merge($this->getServerData(), [
            'app' => $this->getAppData($app),
            'plans' => $formatted_plans,
            'plan_ids' => $plan_ids,
            'features' => $features->map(function ($feature) {
                return [
                    'label' => $feature->label,
                    'value' => $feature->name,
                    'description' => $feature->description,
                    'settings' => $feature->admin_settings(),
                ];
            }),
            'configs' => $first_plan_configs,
            'breadcrumbs' => $this->breadcrumbs($app),
        ]));
    }

    public function edit(Request $request, Application $app)
    {
        $plans = $this->getPlans($request, $app);
        $plan_ids = $plans->pluck('id')->toArray();
        $formatted_plans = $plans->map(function ($plan) {
            return $this->formatPlan($plan);
        })->values();

        return inertia()->render('Admin/Applications/Plans/BulkEdit/BulkEditSettings', array_merge($this->getServerData(), [
            'app' => $this->getAppData($app),
            'plans' => $formatted_plans,
            'plan_ids' => $plan_ids,
            'breadcrumbs' => $this->breadcrumbs($app),
        ]));
    }

    public function update(Request $request, Application $app)
    {
        $plan_ids = $request->input('plan_ids', []);
        $plans = AppPlan::whereIn('id', $plan_ids)->where('application_id', $app->id)->get();

        $enabledCurrencies = json_decode(SettingsFacade::get('enabled_currencies', '["USD"]'), true) ?: ['USD'];
        $components = ['base', 'standard', 'basic', 'storage'];

        $currencyRules = [];
        foreach ($enabledCurrencies as $currency) {
            foreach ($components as $component) {
                $currencyRules["plans.*.prices.{$component}.{$currency}.amount"] = 'numeric|nullable';
                $currencyRules["plans.*.prices.{$component}.{$currency}.price_id"] = 'string|max:50|nullable';
            }
        }

        $request->validate(array_merge([
            'plan_ids' => 'array',
            'plans.*.name' => 'required|string',
            'plans.*.description' => 'nullable|string',
            'plans.*.server_type' => 'required|in:separate,shared',
            'plans.*.default' => 'nullable',
            'plans.*.payment_enabled' => 'nullable',
            'plans.*.admin_access' => 'nullable|bool',
            'plans.*.base.storage' => 'numeric|nullable',
            'plans.*.base.max' => 'numeric|nullable',
            'plans.*.standard.max' => 'numeric|nullable',
            'plans.*.standard.storage' => 'numeric|nullable',
            'plans.*.basic.enabled' => 'nullable|boolean',
            'plans.*.basic.amount' => 'numeric|nullable',
            'plans.*.basic.max' => 'numeric|nullable',
            'plans.*.basic.storage' => 'numeric|nullable',
            'plans.*.storage.max' => 'numeric|nullable',
            'plans.*.storage.amount' => 'numeric|nullable',
            'plans.*.domain_enabled' => 'nullable',
            'plans.*.domain_max' => 'numeric|nullable',
            'plans.*.web_server' => 'numeric|nullable|exists:servers,id',
            'plans.*.database_server' => 'numeric|nullable|exists:servers,id',
            'plans.*.sso_server' => 'numeric|nullable|exists:servers,id',
            'plans.*.shared_app' => 'numeric|nullable|exists:app_instances,id',
            'plans.*.expires_after' => 'nullable|numeric',
            'plans.*.trial_for' => 'nullable|numeric',
        ], $currencyRules));

        // A single-organization install has no limits to set: it always has as many as it needs
        $unlimited = Tenancy::isSingle();

        foreach ($plans as $plan) {
            $d = $request->input("plans.{$plan->id}", []);
            if (empty($d)) {
                continue;
            }

            $plan->name = Arr::get($d, 'name');
            $plan->description = Arr::get($d, 'description');
            $plan->features = Arr::get($d, 'displayed_features', []);
            $plan->payment_enabled = Arr::get($d, 'payment_enabled');
            $plan->web_server_id = Arr::get($d, 'web_server');
            $plan->database_server_id = Arr::get($d, 'database_server');
            $plan->sso_server_id = Arr::get($d, 'sso_server');
            $plan->shared_app_id = Arr::get($d, 'shared_app');
            $plan->domain_enabled = Arr::get($d, 'domain_enabled');
            $plan->domain_max = $unlimited ? null : Arr::get($d, 'domain_max');
            $planSettings = [
                'server_type' => Arr::get($d, 'server_type'),
                'admin_access' => Arr::get($d, 'admin_access'),
                'base.storage' => (int) Arr::get($d, 'base.storage'),
                'base.max' => $unlimited ? 0 : (int) Arr::get($d, 'base.max'),
                'standard.max' => $unlimited ? 0 : (int) Arr::get($d, 'standard.max'),
                'standard.storage' => (int) Arr::get($d, 'standard.storage'),
                'basic.enabled' => (bool) Arr::get($d, 'basic.enabled'),
                'basic.amount' => (int) Arr::get($d, 'basic.amount'),
                'basic.max' => $unlimited ? 0 : (int) Arr::get($d, 'basic.max'),
                'basic.storage' => (int) Arr::get($d, 'basic.storage'),
                'storage.max' => $unlimited ? 0 : (int) Arr::get($d, 'storage.max'),
                'storage.amount' => (int) Arr::get($d, 'storage.amount'),
                'expires_after' => (int) Arr::get($d, 'expires_after'),
                'trial_for' => (int) Arr::get($d, 'trial_for'),
            ];

            $plan->updateSettings($planSettings);
            SingleModePlan::enforce($plan);
            PlanWebServer::fillBlank($plan);
            $plan->save();

            $prices = [];
            foreach ($enabledCurrencies as $currency) {
                foreach ($components as $component) {
                    $prices[$component][$currency] = [
                        'amount' => Arr::get($d, "prices.{$component}.{$currency}.amount"),
                        'price_id' => Arr::get($d, "prices.{$component}.{$currency}.price_id"),
                    ];
                }
            }
            $plan->syncPrices($prices);

            if (Arr::get($d, 'default', false)) {
                ApplicationFacade::plan($plan)->setDefault();
            } else {
                $plan->is_default = false;
                $plan->save();
            }
        }

        Cache::flush();

        $query_string = implode('&', array_map(fn ($id) => 'plans[]='.$id, $plan_ids));

        return redirect("/admin/apps/{$app->slug}/plans/bulk-edit/edit?{$query_string}")
            ->with('success', __('admin.applications.plans.bulk_updated'));
    }

    public function editFeatures(Request $request, Application $app)
    {
        $plans = $this->getPlans($request, $app);
        $features = ApplicationFacade::profile($app->slug)->features();
        $plan_ids = $plans->pluck('id')->toArray();

        $formatted_plans = $plans->map(function ($plan) {
            $settings = $plan->publicSettings();
            $plan_features = ApplicationFacade::plan($plan)->features()->all();
            $settings['features'] = $plan_features;

            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'settings' => $settings,
            ];
        })->values();

        return inertia()->render('Admin/Applications/Plans/BulkEdit/BulkEditFeatures', [
            'enabled_currencies' => json_decode(SettingsFacade::get('enabled_currencies', '["USD"]'), true) ?: ['USD'],
            'app' => $this->getAppData($app),
            'plans' => $formatted_plans,
            'plan_ids' => $plan_ids,
            'features' => $features->map(function ($feature) {
                return [
                    'label' => $feature->label,
                    'type' => $feature->type,
                    'input' => $feature->input,
                    'value' => $feature->name,
                    'description' => $feature->description,
                    'settings' => FeatureSettings::schema((array) $feature->admin_settings()),
                ];
            }),
            'breadcrumbs' => $this->breadcrumbs($app),
        ]);
    }

    public function updateFeatures(Request $request, Application $app)
    {
        $plan_ids = $request->input('plan_ids', []);
        $plans = AppPlan::whereIn('id', $plan_ids)->where('application_id', $app->id)->get();

        $request->validate([
            'plan_ids' => 'array',
            'plans.*.features' => 'array|nullable',
            'plans.*.features.*.prices' => 'array|nullable',
            'plans.*.features.*.prices.*.amount' => 'numeric|nullable',
            'plans.*.features.*.prices.*.price_id' => 'string|max:50|nullable',
        ]);

        foreach ($plans as $plan) {
            $plan_features = $request->input("plans.{$plan->id}.features");
            if ($plan_features !== null) {
                ApplicationFacade::plan($plan)->updateFeatures($plan_features);
            }
        }

        $query_string = implode('&', array_map(fn ($id) => 'plans[]='.$id, $plan_ids));

        return redirect("/admin/apps/{$app->slug}/plans/bulk-edit/features?{$query_string}")
            ->with('success', __('admin.applications.plans.features_updated', ['plan' => 'all plans']));
    }

    public function editConfigurations(Request $request, Application $app)
    {
        $plans = $this->getPlans($request, $app);
        $plan_ids = $plans->pluck('id')->toArray();

        $formatted_plans = $plans->map(function ($plan) use ($app) {
            $configs = ApplicationFacade::configurations($app, $plan, true);
            // What a plan adds for itself is given a label and a group like the profile's, as on the plan's own page
            $additional_configs = array_map(
                fn (array $config) => ConfigurationDefinition::normalize((string) $config['name'], $config, ConfigurationDefinition::PLAN),
                $plan->additionalConfigs(),
            );

            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'configs' => array_merge($configs, $additional_configs),
            ];
        })->values();

        // Use first plan's config keys as the schema for table rows
        $config_schema = $formatted_plans->first()['configs'] ?? [];

        return inertia()->render('Admin/Applications/Plans/BulkEdit/BulkEditConfigurations', [
            'app' => $this->getAppData($app),
            'plans' => $formatted_plans,
            'plan_ids' => $plan_ids,
            'config_schema' => $config_schema,
            'predefined_values' => PredefinedValues::all(),
            'groups' => PlanSettingsForm::groups($config_schema),
            'breadcrumbs' => $this->breadcrumbs($app),
        ]);
    }

    // The settings the charts of all the selected plans have, that none of them has yet, for the box that adds one
    public function chartSettings(Request $request, Application $app, PlanChartSettings $chart_settings)
    {
        return response()->json($chart_settings->forPlans($this->getPlans($request, $app)));
    }

    public function updateConfigurations(Request $request, Application $app)
    {
        $plan_ids = $request->input('plan_ids', []);
        $plans = AppPlan::whereIn('id', $plan_ids)->where('application_id', $app->id)->get();

        $rules = [];
        $additional = [];

        foreach ($plans as $plan) {
            $plan_data = (array) $request->input("plans.{$plan->id}", []);
            $configurations = (array) Arr::get($plan_data, 'configurations', []);
            $input = (array) Arr::get($plan_data, 'additionalConfigs', []);

            $rules = array_merge($rules, PlanSettingsForm::rules($plan, $configurations, $input, "plans.{$plan->id}."));
            $additional[$plan->id] = PlanSettingsForm::additional($plan, $configurations, $input);
        }

        $validated = $request->validate($rules);

        foreach ($plans as $plan) {
            if (empty($request->input("plans.{$plan->id}", []))) {
                continue;
            }

            PlanSettingsForm::apply($plan, (array) Arr::get($validated, "plans.{$plan->id}.configurations", []), $additional[$plan->id]);
        }

        Cache::flush();

        $query_string = implode('&', array_map(fn ($id) => 'plans[]='.$id, $plan_ids));

        return redirect("/admin/apps/{$app->slug}/plans/bulk-edit/configurations?{$query_string}")
            ->with('success', __('admin.applications.plans.configurations_updated', ['plan' => 'all plans']));
    }
}
