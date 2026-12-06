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
    public function approve(string $registration)
    {
        [$approvals, $registration] = $this->find($registration);
        if (! $registration) {
            return $this->gone();
        }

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

    public function reject(string $registration)
    {
        [$approvals, $registration] = $this->find($registration);
        if (! $registration) {
            return $this->gone();
        }

        $name = $this->nameOf($registration);

        try {
            $approvals->reject($registration);
        } catch (RegistrationCannotBeApproved $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('success', __('messages.org_registration.rejected', ['name' => $name]));
    }

    /**
     * Only an administrator of the organization the person registered with can answer. There is no
     * telling a registration that was answered meanwhile from one that is another organization's:
     * neither is found, and the administrator is told it is gone, which it is as far as they can see.
     *
     * @return array{0: Approvals, 1: OrgUserRegistration|null}
     */
    private function find(string $id): array
    {
        Gate::authorize('admin');
        $organization = auth()->user()->organization;

        return [
            new Approvals($organization),
            OrgUserRegistration::where('organization_id', $organization->id)->find($id),
        ];
    }

    private function gone()
    {
        return back()->withErrors(['approval' => RegistrationCannotBeApproved::gone()->getMessage()]);
    }

    private function nameOf(OrgUserRegistration $registration): string
    {
        $details = $registration->details ?? [];

        return trim(($details['first_name'] ?? '').' '.($details['last_name'] ?? '')) ?: $registration->email;
    }
}
