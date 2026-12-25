<?php

namespace App\Http\Controllers\Admin\Applications\Plans;

use App\Application;
use App\AppPlan;
use App\Http\Controllers\Controller;
use App\Support\ExampleAppInstance;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\InstanceSettings\ConfigurationDefinition;
use App\Support\InstanceSettings\DraftPlanStore;
use App\Support\InstanceSettings\LivePlanStore;
use App\Support\InstanceSettings\PlanChartSettings;
use App\Support\InstanceSettings\PlanSettingsForm;
use App\Support\InstanceSettings\PlanSettingsStore;
use App\Support\PlanHistory\PlanDrafts;
use App\Support\InstanceSettings\PredefinedValues;
use App\Support\PlanBreadcrumbs;
use App\Support\PlanValuesPreview;
use App\Support\Volumes\PlanVolumes;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class Configurations extends Controller
{
    public function edit(Request $request, Application $app, AppPlan $plan, PlanDrafts $drafts)
    {
        abort_unless($plan->hasFullSettings(), 404);

        // A link to a draft that has since been published or discarded shows the plan
        if ($request->query('for') === 'draft' && ! $plan->draft()->exists()) {
            return redirect()->route('app.plans.configurations.edit', [$app, $plan]);
        }

        $store = $this->store($request, $plan);
        // The copy being edited: the live plan or its draft
        $copy = $store->plan();

        $configs = ApplicationFacade::configurations($app, $copy, true);
        // A setting the plan added for itself is given a label and a group like the ones the profile declares
        $additionalConfigs = array_map(
            fn (array $config) => ConfigurationDefinition::normalize((string) $config['name'], $config, ConfigurationDefinition::PLAN),
            $copy->additionalConfigs(),
        );
        $configs = array_merge($configs, $additionalConfigs);

        // What the plan says of who may change each of the profile's: its own choice, else the profile's
        foreach ($configs as $name => $config) {
            if (empty($config['additional'])) {
                $configs[$name]['customer_editable'] = ConfigurationDefinition::personalized($config, $copy, (string) $name);
            }
        }

        return inertia()->render('Admin/Applications/Plans/PlanConfigurations', [
            'app' => [
                'id' => $app->id,
                'name' => $app->name,
                'slug' => $app->slug,
            ],
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'hidden' => $plan->hidden,
                'full_settings' => $plan->hasFullSettings(),
                'tabs' => $plan->tabs(),
            ],
            'copy' => $store instanceof DraftPlanStore ? 'draft' : 'live',
            'drafts' => $drafts->summary($plan),
            'configs' => $configs,
            'groups' => PlanSettingsForm::groups($configs),
            'keeping' => PlanSettingsForm::keeping($plan, array_keys($configs)),
            'volumes' => PlanVolumes::fields($plan),
            'predefinedValues' => PredefinedValues::all(),
            'breadcrumbs' => PlanBreadcrumbs::for($app, $plan),
        ]);
    }

    // The apps on the plan that keep a value of their own for one setting, for the list beside its count
    public function instances(Application $app, AppPlan $plan, string $name)
    {
        abort_unless($plan->hasFullSettings() && $plan->application_id === $app->id, 404);

        return response()->json(array_map(fn (array $found) => $found + [
            'url' => route('organizations.app.edit', ['organization' => $found['organization_id'], 'app' => $found['id']]),
        ], PlanSettingsForm::instances($plan, $name)));
    }

    // The settings of the plan's chart it doesn't have yet, for the box that adds one. Read when the box is opened,
    // as it can mean downloading the chart.
    public function chartSettings(Request $request, Application $app, AppPlan $plan, PlanChartSettings $chart_settings)
    {
        abort_unless($plan->hasFullSettings() && $plan->application_id === $app->id, 404);

        $store = $this->store($request, $plan);

        // A draft's settings are the ones of the chart of the version it is for
        return response()->json($chart_settings->forPlans([$store->plan()], $store instanceof DraftPlanStore ? $store->draft()->targetVersion : null));
    }

    public function updateVolume(Request $request, Application $app, AppPlan $plan, string $volume)
    {
        abort_unless($plan->hasFullSettings() && $plan->application_id === $app->id, 404);

        $definitions = PlanVolumes::definitions($plan);
        abort_unless(isset($definitions[$volume]), 404);

        PlanVolumes::apply($plan, $volume, $request->validate(PlanVolumes::rules($definitions[$volume], ApplicationFacade::profileFor($plan)->planSetsSizes())));

        return redirect()->route('app.plans.configurations.edit', [$app, $plan])->with('success', __('admin.volumes.plan_updated'));
    }

    // Renders the Helm values the plan's charts would produce with the form's
    // unsaved values, for the live example beside the editor. Nothing is saved.
    public function preview(Request $request, Application $app, AppPlan $plan, PlanValuesPreview $preview)
    {
        $validated = $request->validate([
            'configurations' => 'nullable|array',
            'additionalConfigs' => 'nullable|array',
        ]);

        return response()->json($preview->render(
            $app,
            $plan,
            $validated['configurations'] ?? [],
            $validated['additionalConfigs'] ?? [],
        ));
    }

    // Makes the example instance (on the app's latest version) the preview borrows
    // when the app has no instance yet, then renders the preview from it.
    public function generatePreview(Request $request, Application $app, AppPlan $plan, PlanValuesPreview $preview)
    {
        $validated = $request->validate([
            'configurations' => 'nullable|array',
            'additionalConfigs' => 'nullable|array',
        ]);

        if (! ExampleAppInstance::generate($app, $plan)) {
            return response()->json(['status' => PlanValuesPreview::NO_VERSION, 'charts' => [], 'instance' => null]);
        }

        return response()->json($preview->render(
            $app,
            $plan,
            $validated['configurations'] ?? [],
            $validated['additionalConfigs'] ?? [],
        ));
    }

    public function update(Request $request, Application $app, AppPlan $plan)
    {
        abort_unless($plan->hasFullSettings(), 404);

        $store = $this->store($request, $plan);
        $copy = $store->plan();

        $configurations = (array) $request->input('configurations', []);
        $input = (array) $request->input('additionalConfigs', []);

        $validated = $request->validate(PlanSettingsForm::rules($copy, $configurations, $input) + [
            'customerEditable' => ['nullable', 'array'],
            'customerEditable.*' => ['boolean'],
        ]);

        PlanSettingsForm::apply(
            $plan,
            (array) Arr::get($validated, 'configurations', []),
            PlanSettingsForm::additional($copy, $configurations, $input),
            PlanSettingsForm::editable($copy, $request->has('customerEditable') ? (array) $request->input('customerEditable') : null),
            $store,
        );

        return redirect("/admin/apps/{$app->slug}/plans/{$plan->id}/configurations".($store instanceof DraftPlanStore ? '?for=draft' : ''))->with('success', __('admin.applications.plans.configurations_updated', ['plan' => $plan->name]));
    }

    /**
     * The copy of the plan the request is for: the live plan, or with `for=draft` its draft, which must exist so that
     * a save meant for a draft that is gone never lands on the live plan.
     */
    private function store(Request $request, AppPlan $plan): PlanSettingsStore
    {
        if ($request->input('for') !== 'draft') {
            return new LivePlanStore($plan);
        }

        $draft = $plan->draft;
        abort_unless($draft, 404);

        return new DraftPlanStore($draft);
    }
}
