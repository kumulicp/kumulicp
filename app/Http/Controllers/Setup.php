<?php

namespace App\Http\Controllers;

use App\Actions\Organizations\SubscriptionUpdate;
use App\Enums\TenancyMode;
use App\Plan;
use App\ServerSetting;
use App\Services\Plans\ExamplePlansService;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Action;
use App\Support\Facades\Application;
use App\Support\Facades\Organization;
use App\Support\Facades\Settings;
use App\Support\Facades\Subscription;
use App\Support\Facades\Tenancy;
use App\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Stripe\Customer;
use Stripe\Stripe;

class Setup extends Controller
{
    public function settings()
    {
        // Leave here also as a database connection check
        $installed = ServerSetting::where('key', 'installed')->first();
        if ($installed && ($installed->value == 1)) { // Don't use === because it could be a string
            return redirect('/');
        }

        // Run account manager connection check
        $checks['AccountManager check: '.AccountManager::driver()] = AccountManager::testConnection();

        // Run system checks
        $disabled = explode(',', ini_get('disable_functions'));

        if (config('account_manager.driver') === 'ldap' || config('auth.guards.web.provider') === 'ldap') {
            $checks[__('setup.extension', ['extension' => 'ldap'])] = extension_loaded('ldap');
        }
        $checks[__('setup.extension', ['extension' => 'intl'])] = extension_loaded('intl');
        $checks[__('setup.extension', ['extension' => 'zip'])] = extension_loaded('zip');
        $checks[__('setup.extension', ['extension' => 'mysqli'])] = extension_loaded('mysqli');
        $checks[__('setup.extension', ['extension' => 'curl'])] = extension_loaded('curl');
        $checks[__('setup.function', ['function' => 'curl_exec'])] = ! in_array('curl_exec', $disabled);

        // A single-organization install has no billing, so a Stripe setup that
        // isn't working yet must not block it (only known here when fixed ahead
        // of time with TENANCY_MODE; the form's choice comes after these checks)
        if (Tenancy::installerMode() !== TenancyMode::Single && config('billing.default') === 'stripe' && ! is_null(config('services.stripe.key')) && ! is_null(config('services.stripe.secret'))) {
            try {
                Stripe::setApiKey(config('services.stripe.secret'));
                // Attempt to retrieve a list of test customers (will be empty if new)
                $customers = Customer::all(['limit' => 1]);

                $checks[__('setup.stripe_connection')] = true;
            } catch (\Exception $e) {
                $checks[__('setup.stripe_connection')] = false;
            }
        }

        foreach ($checks as $check) {
            if (! $check) {
                return inertia('Setup/SetupChecks', [
                    'checks' => $checks,
                ]);
            }
        }

        return inertia('Setup/SetupSettings', [
            'tenancy' => [
                'mode' => Tenancy::installerDefault()->value,
                'locked' => Tenancy::installerMode() !== null,
                'options' => collect(TenancyMode::cases())->map(fn (TenancyMode $mode) => [
                    'value' => $mode->value,
                    'label' => $mode->label(),
                    'description' => $mode->description(),
                ])->values(),
            ],
        ]);
    }

    public function build(Request $request)
    {

        if (Settings::get('installed', 0) == 1) {
            return redirect('/');
        }

        // A mode fixed with TENANCY_MODE wins over the form
        $mode = Tenancy::installerMode()
            ?? TenancyMode::tryFrom((string) $request->input('tenancy_mode'))
            ?? TenancyMode::Multi;

        $data = $request->validate([
            'tenancy_mode' => ['nullable', Rule::enum(TenancyMode::class)],
            'organization_name' => [Rule::requiredIf($mode === TenancyMode::Single), 'nullable', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:100', 'lowercase'],
            'contact_email' => ['required', 'string', 'max:100', 'unique:users,email', 'lowercase'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'slug' => ['required', 'string', 'max:30', 'alpha_dash', 'lowercase'],
            'contact_first_name' => ['required', 'string', 'max:100'],
            'contact_last_name' => ['required', 'string', 'max:100'],
        ]);

        // Stored first: everything created below can depend on the mode
        Tenancy::set($mode);

        // Create Subscription with unlimited access
        $plan = new Plan;
        $plan->name = __('setup.plan.name');
        $plan->description = __('setup.plan.description');
        $plan->org_type = 'business';
        $plan->type = 'app';
        $plan->app_plans = json_decode('{}', true);
        $plan->settings = json_decode('{"base": {"price": null, "storage": null, "price_id": null}, "basic": {"max": null, "name": null, "price": null, "amount": null, "storage": null, "price_id": null}, "email": {"max": null, "price": null, "storage": null, "price_id": null}, "storage": {"max": null, "price": null, "amount": null, "price_id": null}, "standard": {"max": null, "price": null, "storage": null, "price_id": null}, "application": {"max": null, "price": null, "price_id": null}, "suborganizations": {"enabled": false}}', true);
        // The one organization of a single-organization install has nothing to subscribe to, so it gets
        // every option a plan can switch on. Payment and sub-organizations stay off: they only exist
        // for a hosting provider's customers.
        $plan->domain_enabled = $mode === TenancyMode::Single;
        $plan->email_enabled = $mode === TenancyMode::Single;
        if ($mode === TenancyMode::Single) {
            // Connecting a domain you own. Registering or transferring one needs a payment method.
            $plan->updateSettings(['domains.connect' => true]);
        }
        // Nothing to choose between in a single-organization install: its one plan is the default
        $plan->is_default = $mode === TenancyMode::Single;
        $plan->archive = true;
        $plan->save();

        // Create Organization Account
        $organization = new \App\Organization;
        $organization->slug = Str::snake($data['slug']);
        $organization->name = $mode === TenancyMode::Single ? $data['organization_name'] : __('setup.first_org');
        $organization->description = $organization->name;
        $organization->email = $data['contact_email'];
        // Required columns the installer doesn't ask for; the organization settings page fills them in
        foreach (['phone_number', 'contact_phone_number', 'street', 'zipcode', 'city', 'state', 'country'] as $column) {
            $organization->$column = '';
        }
        $organization->api_token = Str::random(60);
        $organization->contact_first_name = $data['contact_first_name'];
        $organization->contact_last_name = $data['contact_last_name'];
        $organization->contact_email = $data['contact_email'];
        $organization->secretpw = Str::password(20, true, true, false, false);
        $organization->status = 'active';
        $organization->type = 'superaccount';
        $organization->plan_id = $plan->id;
        $organization->settings = ['step' => 4];
        $organization->save();
        Organization::setOrganization($organization);

        try {
            AccountManager::initiate();
            AccountManager::accounts()->create($organization);
            $user = AccountManager::users()->add([
                'username' => $data['username'],
                'password' => $data['password'],
                'first_name' => $data['contact_first_name'],
                'last_name' => $data['contact_last_name'],
                'email' => $data['contact_email'],
                'is_allowed' => true,
            ]);
            $user->permissions()->addControlPanelAccess(verified: true);
            $user->permissions()->addControlPanelAdminAccess();
        } catch (\Throwable $e) {
            report($e);
            $organization->delete();
            $plan->delete();
            foreach (ServerSetting::all() as $setting) {
                $setting->delete();
            }
            throw new \Exception($e->getMessage());
        }

        $organization->save();

        // Example tiers are a convenience for admins, so a failure here must not abort the install
        try {
            (new ExamplePlansService)->create();
        } catch (\Throwable $e) {
            report($e);
        }

        // The apps the installation can offer, with the version and default plan each one recommends.
        // Also done by `upgrade`, so a failure here must not abort the install either.
        try {
            Application::all();
        } catch (\Throwable $e) {
            report($e);
        }

        $subscription = Subscription::all();
        // This task will confirm cronjob running and setup domain
        $task_subscription = Action::execute(new SubscriptionUpdate($organization, $subscription), background: true);

        // Set server as installed
        Settings::update('installed', 1);

        return redirect('/')->with('success', __('setup.complete'));
    }
}
