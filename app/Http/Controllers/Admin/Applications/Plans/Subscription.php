<?php

namespace App\Http\Controllers\Admin\Applications\Plans;

use App\Application;
use App\AppPlan;
use App\Http\Controllers\Controller;
use App\Support\Facades\Application as ApplicationFacade;
use App\Support\Facades\Settings as SettingsFacade;
use App\Support\PlanBreadcrumbs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * What organizations pay for with a plan: its prices, how it is billed, the trial, and what is shown on it.
 * Only the plans organizations subscribe to have it, so a shared app's hidden plan has none, and a
 * single-organization install, where nobody subscribes, has none at all (see AppPlan::tabs()).
 */
class Subscription extends Controller
{
    private const COMPONENTS = ['base', 'standard', 'basic', 'storage'];

    public function edit(Application $app, AppPlan $plan)
    {
        abort_unless($plan->tabs()['subscription'], 404);

        $profile = ApplicationFacade::profileFor($plan);

        return inertia()->render('Admin/Applications/Plans/PlanSubscription', [
            'enabled_currencies' => $this->currencies(),
            'app' => [
                'id' => $app->id,
                'name' => $app->name,
                'slug' => $app->slug,
                'can' => [
                    'additional_user_storage' => $profile->isCompatible('additional_user_storage'),
                ],
            ],
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'features' => $plan->features ?? [],
                'payment_enabled' => $plan->payment_enabled,
                'expires_after' => $plan->setting('expires_after'),
                'trial_for' => $plan->setting('trial_for'),
                'settings' => $plan->publicSettings(),
                'archived' => $plan->archive,
                'hidden' => $plan->hidden,
                'full_settings' => $plan->hasFullSettings(),
                'tabs' => $plan->tabs(),
            ],
            'breadcrumbs' => PlanBreadcrumbs::for($app, $plan),
        ]);
    }

    public function update(Request $request, Application $app, AppPlan $plan)
    {
        abort_unless($plan->tabs()['subscription'], 404);

        $currencies = $this->currencies();

        $currency_rules = [];
        foreach ($currencies as $currency) {
            foreach (self::COMPONENTS as $component) {
                $currency_rules["prices.{$component}.{$currency}.amount"] = 'numeric|nullable';
                $currency_rules["prices.{$component}.{$currency}.price_id"] = 'string|max:50|nullable';
            }
        }

        $request->validate([
            'displayed_features' => 'nullable',
            'payment_enabled' => 'nullable|boolean',
            'expires_after' => 'nullable|numeric',
            'trial_for' => 'nullable|numeric',
            'basic.amount' => 'numeric|nullable',
            'storage.amount' => 'numeric|nullable',
        ] + $currency_rules);

        $plan->features = $request->displayed_features ?? [];
        $plan->payment_enabled = $request->boolean('payment_enabled');
        $plan->updateSettings([
            'basic.amount' => (int) $request->input('basic.amount'),
            'storage.amount' => (int) $request->input('storage.amount'),
            'expires_after' => (int) $request->input('expires_after'),
            'trial_for' => (int) $request->input('trial_for'),
        ]);
        $plan->save();

        $prices = [];
        foreach ($currencies as $currency) {
            foreach (self::COMPONENTS as $component) {
                $prices[$component][$currency] = [
                    'amount' => $request->input("prices.{$component}.{$currency}.amount"),
                    'price_id' => $request->input("prices.{$component}.{$currency}.price_id"),
                ];
            }
        }
        $plan->syncPrices($prices);

        Cache::flush();

        return redirect("/admin/apps/{$app->slug}/plans/{$plan->id}/subscription")->with('success', __('admin.applications.plans.added', ['plan' => $plan->name]));
    }

    /**
     * @return list<string>
     */
    private function currencies(): array
    {
        return json_decode(SettingsFacade::get('enabled_currencies', '["USD"]'), true) ?: ['USD'];
    }
}
