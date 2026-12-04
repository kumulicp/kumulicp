<?php

namespace App\Http\Controllers\Account;

use App\Actions\Domains\UpdateDnsRecords;
use App\Actions\Organizations\SubscriptionUpdate;
use App\AppInstance;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Jobs\Applications\UpdateLDAPGroups;
use App\OrgDomain;
use App\OrgSubdomain;
use App\Rules\HostLabel;
use App\Rules\OrgSubdomainAvailable;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Action;
use App\Support\Facades\Application;
use App\Support\Facades\Billing;
use App\Support\Facades\Domain;
use App\Support\Facades\Organization;
use App\Support\Facades\Subscription;
use App\Support\Facades\Tenancy;
use App\Support\InstanceSettings\CustomerSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class Applications extends Controller
{
    public function index()
    {
        $organization = Organization::account();
        $apps = Organization::apps(['organization', 'version', 'application']);
        // An admin of a single-organization install manages an app from the same list
        $can_manage = Tenancy::isSingle() && Gate::allows('admin');

        if (! $apps->isEmpty()) {
            return inertia('Organization/Apps/AppsList', [
                'apps' => $apps->map(function ($app) use ($can_manage) {
                    $tasks = $app->tasks()->where('background', 0)->whereIn('status', TaskStatus::openValues())->get();

                    return [
                        'id' => $app->id,
                        'name' => $app->label,
                        'slug' => $app->application->slug,
                        'has_admin_address' => ! is_null($app->version->admin_path),
                        'status' => $app->status,
                        'maintenance' => $app->inMaintenance(),
                        'manage_url' => $can_manage ? "/admin/organizations/{$app->organization_id}/apps/{$app->id}" : null,
                        'address' => $app->address(),
                        'admin_address' => $app->admin_address(),
                        'tasks' => $tasks->map(function ($task) {
                            return [
                                'id' => $task->id,
                                'name' => $task->action_slug,
                                'description' => $task->description,
                            ];
                        })->push($app->deactivate_at || $app->status === 'deleting' ? [
                            'id' => 0,
                            'name' => '',
                            'description' => $app->isBeingRemoved()
                                ? __('labels.deleting')
                                : __('labels.deactivates', ['date' => $app->deactivate_at->format('M d Y')]),
                        ] : []),
                        'organization' => [
                            'name' => $app->organization->name,
                        ],
                    ];
                }),
                'multiple_orgs' => $organization->suborganizations()->count() > 0,
            ]);
        }

        return redirect('/discover');
    }

    public function show(AppInstance $app)
    {
        return redirect('/apps/'.$app->id.'/edit');
    }

    public function edit(AppInstance $app)
    {
        Gate::authorize('edit-app', $app);

        $organization = Organization::account();
        $version = $app->version()->where('status', 'active')->first();

        $parent_app_instance = $app->parent()->with(['application', 'primary_domain'])->first();

        // Only an app installed inside another of the same organization's (a CiviCRM in a WordPress) is an
        // addon to it. The shared app a child registers with (a Nextcloud, an ERPNext) is another
        // organization's, and not the child's to link to.
        $is_addon = $parent_app_instance && $parent_app_instance->organization_id === $app->organization_id;

        // Whose address the app is reached at follows the application's domain option: 'parent' apps (the
        // children of one Nextcloud, an addon in a WordPress) are reached at their parent's, while others
        // (a multisite ERPNext) have a domain of their own, which the domain list below picks.
        $plan = $app->plan;
        $inherits_domain = $parent_app_instance && $plan?->hasDomainOption('parent');

        $domains = [];
        $parent_domains = [];
        $can_add_custom_subdomains = (bool) $plan?->hasDomainOption('subdomains');
        if ($plan?->canUpdateDomain() && ! $plan->hasDomainOption('parent')) {
            $domains = Application::instance($app)->availableDomains()->map(function ($domain) {
                return [
                    'text' => $domain->name,
                    'value' => $domain->id,
                ];
            });

            if ($can_add_custom_subdomains) {
                $domains->push([
                    'text' => $app->base_domain(),
                    'value' => 0,
                ])->push([
                    'text' => 'Add New Subdomain',
                    'value' => 'connection',
                ]);

                $parent_domains = $organization->domains()->active()->primary()->get()->map(function ($domain) {
                    return [
                        'text' => $domain->name,
                        'value' => $domain->id,
                    ];
                });
            }

            $domains = $domains->all();
        }

        $tasks = $app->tasks()->where('background', 0)->whereIn('status', TaskStatus::openValues())->get();

        $features = collect(Application::instance($app)->features()->optional($app))->map(function ($customization) {
            return [
                'label' => $customization['label'],
                'description' => $customization['description'],
                'name' => $customization['name'],
                'status' => $customization['status'] == 'enabled',
                // An admin overrode the plan's for this app: what the customer chooses is not read
                'locked' => (bool) ($customization['override'] ?? false),
                'price' => Arr::get($customization, 'price') ? '$'.$customization['price'] : null,
            ];
        });

        // What the app has of what they may change, which is an admin's override where there is one
        $settings = CustomerSettings::fields($app);

        return inertia('Organization/Apps/AppEdit', [
            'app' => [
                'name' => $app->application->name,
                'slug' => $app->application->slug,
                'id' => $app->id,
                'domain' => $app->primary_domain ? $app->primary_domain->id : 0,
                'parent_app' => $is_addon ? [
                    'id' => $parent_app_instance->id,
                    'name' => $parent_app_instance->application->name,
                ] : null,
                // Shown when it can't be changed here: it is the parent's
                'inherited_domain' => $inherits_domain ? [
                    'domain' => $app->domain(),
                    'address' => $app->address(),
                ] : null,
                'label' => $app->label,
                'status' => $app->status,
                'maintenance' => $app->inMaintenance(),
                'organization' => $organization->suborganizations()->count() > 0 ? [
                    'name' => $app->organization->name,
                ] : null,
                'admin_access' => $app->plan->setting('admin_access', false),
                'admin_password' => $app->api_password(),
                'self_registration_enabled' => $app->selfRegistrationEnabled(),
                // The link of the organization the app belongs to, which is a suborganization's own when the app
                // is one of its apps: registering there makes a user of that suborganization
                'registration_url' => route('public.org.register', ['organization' => $app->organization->slug]),
            ],
            'can_enable_self_registration' => $app->canEnableSelfRegistration(),
            // The link is the organization's, not the app's: say everything it hands out, roles included
            'registration_access' => $app->canEnableSelfRegistration() ? $app->organization->selfRegistrationAccess($app) : [],
            'customizations' => $features,
            'settings' => $settings,
            'domains' => $domains,
            'tasks' => $tasks->map(function ($task) {
                return [
                    'id' => $task->id,
                    'name' => $task->action_slug,
                    'description' => $task->description,
                ];
            }),
            'parent_domains' => $parent_domains,
            'can' => [
                'update_app' => $app->status === 'active',
                'add_custom_subdomain' => $can_add_custom_subdomains,
            ],
            'breadcrumbs' => [
                [
                    'url' => '/apps',
                    'label' => 'Apps',
                ],
                [
                    'label' => $app->label,
                ],
            ],
        ]);
    }

    public function update(Request $request, AppInstance $app)
    {
        Gate::authorize('edit-app', $app);

        if ($app->status === 'updating') {
            return back()->with('error', 'Unable to update app while updates in progress');
        }

        $validateConfigurations = Application::validateConfigurations($app->application, true, $app->plan);
        $validated = $request->validate(array_merge([
            'label' => 'required|string|max:100',
            'domain' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail) use ($app) {
                    // The edit form always posts the app's current domain, even when the domain picker is
                    // hidden (or the domain is no longer one the app could be given). Keeping the domain it
                    // already has is not a choice, so it must not block saving other fields like the label.
                    if ($this->isCurrentDomain($app, $value)) {
                        return;
                    }

                    if ($value === 0 && ! $app->plan?->hasDomainOption('base')) {
                        $fail(__('organization.domain.denied.type'));

                        return;
                    }

                    if ($value === 'connection' && ! $app->plan?->hasDomainOption('subdomains')) {
                        $fail(__('organization.domain.denied.type'));

                        return;
                    }

                    if ($value === 0 || $value === 'connection') {
                        return true;
                    }
                    $domain = OrgSubdomain::find($value);

                    if (! $domain) {
                        $fail(__('organization.domain.denied.exists'));

                        return;
                    }

                    $gate = Gate::inspect('domain-direct-to-app-instance', [$domain, $app]);

                    if (! $gate->allowed()) {
                        $fail($gate->message());
                    }
                },
            ],
            'parent_domain' => 'nullable|required_if:domain,connection|numeric|exists:org_domains,id',
            'subdomain' => ['nullable', 'required_if:domain,connection', 'string', 'lowercase', new HostLabel, new OrgSubdomainAvailable($app)],
            'self_registration_enabled' => 'boolean',
            // The ones they gave back to the plan's
            'reset_configurations' => 'nullable|array',
            'reset_configurations.*' => 'string',
        ], $validateConfigurations));

        $customizations = $request->input('customizations') ?? [];
        $app->label = $validated['label'];
        $app->save();

        if ($app->canEnableSelfRegistration()) {
            $app->updateSetting('self_registration_enabled', $request->boolean('self_registration_enabled'));
        }

        $current_subdomain = $app->primary_domain;

        // Added to custom domains
        if ($validated['domain'] === 'connection') {
            $parent_domain = OrgDomain::where('id', $validated['parent_domain'])->where('organization_id', $app->organization->id)->first();

            if ($parent_domain) {
                $subdomain = Domain::addSubdomain($validated['subdomain'], $parent_domain, $app);

                if (! Gate::allows('domain-direct-to-app-instance', [$subdomain, $app])) {
                    return redirect('/apps/'.$app->id.'/edit')->with('error', __('organization.domain.denied.ip', ['domain' => $subdomain->name, 'ip' => $app->web_server->server->ip]));
                }
            } else {
                return redirect('/apps/'.$app->id.'/edit')->with('error', __('organization.domain.denied.exists'));
            }
        } else {
            // Can find directly since it should already be validated
            $subdomain = OrgSubdomain::find($validated['domain']);
        }

        $application = Application::instance($app);

        if (is_array($customizations) && count($customizations) > 0) {
            $application->features()->update($customizations);
            $application->updateCustomizations();
            Action::execute(new SubscriptionUpdate($application->organization, Subscription::all()), background: true); // TODO Check that customization change affects invoice

            UpdateLDAPGroups::dispatch($application->get());
            // Update all users access types if feature affects permissions
            if ($application->features()->hasRolesDependentOnUpdatedFeatures()) {
                AccountManager::users()->updateAllUsersAccessType();
            }

        }

        $application->updatePrimaryDomain($subdomain);

        // What they chose, and not every value the page shows: one they left as it was is not theirs to have written
        CustomerSettings::apply($app, $validated['configurations'] ?? [], $validated['reset_configurations'] ?? []);

        $application->save();

        if ($current_subdomain && $current_subdomain->domain->type === 'managed') {
            Action::execute(new UpdateDnsRecords($app->organization, $current_subdomain->domain));
        } elseif ($subdomain && $subdomain->domain->type === 'managed') {
            Action::execute(new UpdateDnsRecords($app->organization, $subdomain->domain));
        }

        return redirect('/apps/'.$app->id.'/edit')->with('success', __('organization.app.updated', ['app' => $app->label]));
    }

    /**
     * Whether the submitted domain is the subdomain the app already has.
     */
    private function isCurrentDomain(AppInstance $app, mixed $value): bool
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return false;
        }

        return $app->primary_domain_id !== null && (int) $value === (int) $app->primary_domain_id;
    }

    public function reactivate(Request $request, AppInstance $app)
    {
        Gate::authorize('reactivate-app', $app);

        $app->deactivate_at = null;
        $app->status = 'active';
        $app->save();

        $subscription = Subscription::all();

        Action::execute(new SubscriptionUpdate($app->organization, $subscription));

        return back()->with('success', __('organization.app.reactivated', ['app' => $app->label]));
    }

    public function destroy(Request $request, AppInstance $app)
    {
        Gate::authorize('deactivate-app', $app);

        // periodEnds() can legitimately return null (e.g. no upcoming
        // invoice yet) -- falling back to now() keeps deactivate_at always
        // set, since DeactivatedAppInstanceCheck's sweep only ever matches
        // a non-null date and a null value would leave the app stuck in
        // 'deactivating' forever.
        $app->deactivate_at = (Billing::isBillable() ? Billing::periodEnds() : null) ?? now();

        $app->status = 'deactivating';
        $app->save();

        $subscription = Subscription::all();

        Action::execute(new SubscriptionUpdate($app->organization, $subscription));

        return back()->with('success', __('organization.app.deactivated', ['app' => $app->label, 'date' => $app->deactivate_at->format('M d, Y')]));
    }
}
