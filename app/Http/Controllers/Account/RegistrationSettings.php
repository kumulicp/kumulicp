<?php

namespace App\Http\Controllers\Account;

use App\AppInstance;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Everything an organization decides about people registering themselves, in one place: whether the
 * link is open and what it hands out, who is told about a signup, and whether a signup waits for an
 * administrator. Which apps the link hands out is each app's own switch, on its page: this shows them.
 */
class RegistrationSettings extends Controller
{
    public function show()
    {
        $organization = auth()->user()->organization;
        Gate::authorize('edit-organization', $organization);

        return inertia('Organization/Settings/Registration/RegistrationSettings', [
            'registration_url' => route('public.org.register', ['organization' => $organization->slug]),
            'open' => $organization->hasSelfRegistrationEnabled(),
            // The apps that could hand the link out: the others are not allowed it by their plan, or have no role to give
            'apps' => $organization->app_instances
                ->filter(fn (AppInstance $app) => $app->canEnableSelfRegistration())
                ->map(fn (AppInstance $app) => [
                    'id' => $app->id,
                    'name' => $app->label ?: $app->application->name,
                    'enabled' => $app->selfRegistrationEnabled(),
                    'url' => '/apps/'.$app->id.'/edit',
                ])
                ->values(),
            'settings' => [
                'notify_admins' => (bool) $organization->setting('registration.notify_admins'),
                'require_approval' => (bool) $organization->setting('registration.require_approval'),
            ],
            'breadcrumbs' => [
                ['label' => __('labels.settings'), 'url' => '/settings/organization'],
                ['label' => __('labels.registration')],
            ],
        ]);
    }

    public function update(Request $request)
    {
        $organization = auth()->user()->organization;
        Gate::authorize('edit-organization', $organization);

        $validated = $request->validate([
            'notify_admins' => 'required|boolean',
            'require_approval' => 'required|boolean',
        ]);

        $organization->updateSetting('registration.notify_admins', (bool) $validated['notify_admins']);
        $organization->updateSetting('registration.require_approval', (bool) $validated['require_approval']);
        $organization->save();

        return redirect()->route('organization.settings.registration')->with('success', __('organization.updated'));
    }
}
