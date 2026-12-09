<?php

namespace App\Http\Controllers\Admin\Applications\Plans;

use App\Application;
use App\AppPlan;
use App\Http\Controllers\Controller;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\Facades\Settings as SettingsFacade;
use App\Support\InstanceSettings\FeatureSettings;
use App\Support\PlanBreadcrumbs;
use Illuminate\Http\Request;

class Features extends Controller
{
    public function edit(Application $app, AppPlan $plan)
    {
        abort_unless($plan->hasFullSettings(), 404);

        $features = ApplicationFacade::profileFor($plan)->features();
        $settings = $plan->publicSettings();

        $plan_features = ApplicationFacade::plan($plan)->features()->all();
        $settings['features'] = $plan_features;

        return inertia()->render('Admin/Applications/Plans/PlanFeatures', [
            'enabled_currencies' => json_decode(SettingsFacade::get('enabled_currencies', '["USD"]'), true) ?: ['USD'],
            'app' => [
                'id' => $app->id,
                'name' => $app->name,
                'slug' => $app->slug,
            ],
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'settings' => $settings,
                'hidden' => $plan->hidden,
                'full_settings' => $plan->hasFullSettings(),
                'tabs' => $plan->tabs(),
            ],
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
            'overriding' => FeatureSettings::overriding($plan),
            'breadcrumbs' => PlanBreadcrumbs::for($app, $plan),
        ]);
    }

    // The apps on the plan that have their own say on one feature, for the list beside its count
    public function instances(Application $app, AppPlan $plan, string $name)
    {
        abort_unless($plan->hasFullSettings() && $plan->application_id === $app->id, 404);

        return response()->json(array_map(fn (array $found) => $found + [
            'url' => route('organizations.app.edit', ['organization' => $found['organization_id'], 'app' => $found['id']]),
        ], FeatureSettings::instances($plan, $name)));
    }

    public function update(Request $request, Application $app, AppPlan $plan)
    {
        abort_unless($plan->hasFullSettings(), 404);

        $validated = $request->validate([
            'features' => 'array|nullable',
            'features.*.prices' => 'array|nullable',
            'features.*.prices.*.amount' => 'numeric|nullable',
            'features.*.prices.*.price_id' => 'string|max:50|nullable',
        ]);

        ApplicationFacade::plan($plan)->updateFeatures($request->features ?? []);

        return redirect("/admin/apps/{$app->slug}/plans/{$plan->id}/features")->with('success', __('admin.applications.plans.features_updated', ['plan' => $plan->name]));
    }
}
