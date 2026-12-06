<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\RegisteredUserNotCreated;
use App\Exceptions\RegistrationCannotBeApproved;
use App\Http\Controllers\Controller;
use App\OrgUserRegistration;
use App\Services\Organization\RegistrationApprovals as Approvals;
use Illuminate\Support\Facades\Gate;

/**
 * An administrator's answer to someone who registered and waits for approval. The list they answer from
 * is on the dashboard.
 */
class RegistrationApprovals extends Controller
{
    public function approve(OrgUserRegistration $registration)
    {
        $approvals = $this->approvalsFor($registration);
        $name = $this->nameOf($registration);

        try {
            $approvals->approve($registration);
        } catch (RegistrationCannotBeApproved $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        } catch (RegisteredUserNotCreated) {
            return back()->withErrors(['approval' => __('messages.org_registration.approval_failed')]);
        }

        return back()->with('success', __('messages.org_registration.approved', ['name' => $name]));
    }

    public function reject(OrgUserRegistration $registration)
    {
        $approvals = $this->approvalsFor($registration);
        $name = $this->nameOf($registration);

        try {
            $approvals->reject($registration);
        } catch (RegistrationCannotBeApproved $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('success', __('messages.org_registration.rejected', ['name' => $name]));
    }

    /**
     * Only an administrator of the organization the person registered with can answer. Someone else's
     * registration is not found, as if it were not there.
     */
    private function approvalsFor(OrgUserRegistration $registration): Approvals
    {
        $organization = auth()->user()->organization;

        Gate::authorize('admin');
        abort_unless($registration->organization_id === $organization->id, 404);

        return new Approvals($organization);
    }

    private function nameOf(OrgUserRegistration $registration): string
    {
        $details = $registration->details ?? [];

        return trim(($details['first_name'] ?? '').' '.($details['last_name'] ?? '')) ?: $registration->email;
    }
}
