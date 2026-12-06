<?php

namespace App\Services\Organization;

use App\Exceptions\RegisteredUserNotCreated;
use App\Exceptions\RegistrationCannotBeApproved;
use App\NewUserCode;
use App\Notifications\OrgRegistrationNeedsApproval;
use App\Notifications\OrgRegistrationRejected;
use App\Organization;
use App\OrgUserRegistration;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Organization as OrganizationFacade;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Throwable;

/**
 * What happens to a registration when the organization asks to approve the people who register: it waits
 * for an administrator after the person has typed in their details, and then it becomes an account or is
 * turned down.
 *
 * Nothing here looks at whether the organization asks for approval. Whoever calls it decides that.
 */
class RegistrationApprovals
{
    public function __construct(private Organization $organization) {}

    /**
     * Keeps what was typed in and tells the administrators. The registration stops being a link that
     * can make an account: it only ever becomes one by being approved. It is kept for as long as the
     * administrators have to answer.
     *
     * @param  array{username: string, first_name: string, last_name: string, phone_number?: ?string}  $details
     */
    public function submit(OrgUserRegistration $registration, array $details): void
    {
        if ($registration->status !== OrgUserRegistration::PENDING || $registration->organization_id !== $this->organization->id) {
            throw new LogicException('Only a registration of this organization that is not yet submitted can be submitted.');
        }

        $registration->status = OrgUserRegistration::AWAITING_APPROVAL;
        $registration->details = [
            'username' => $details['username'],
            'first_name' => $details['first_name'],
            'last_name' => $details['last_name'],
            'phone_number' => $details['phone_number'] ?? null,
        ];
        $registration->submitted_at = now();
        $registration->expires_at = now()->addDays((int) config('registration.approval_days'));
        $registration->save();

        $this->tellAdmins($registration);
    }

    /**
     * Makes the account. Everything is checked again, under the lock that adding a user takes: it was
     * a while ago that the person registered, and the plan may be full by now or the name taken.
     * When it cannot be done the registration is left as it was, and the administrator can turn it down.
     *
     * @return NewUserCode the one that sets the password, which the welcome email carries
     *
     * @throws RegistrationCannotBeApproved when it can no longer become an account
     * @throws RegisteredUserNotCreated when making the account failed; nothing is left behind
     */
    public function approve(OrgUserRegistration $registration): NewUserCode
    {
        $organization = $this->organization;
        OrganizationFacade::setOrganization($organization);

        $lock = Cache::lock('add-user-'.$organization->id, 30);
        $lock->block(10);

        try {
            $registration = $this->current($registration);
            $details = $registration->details;

            if (! (new UserAllowance($organization))->allowedFor($organization->selfRegistrationApps())) {
                throw RegistrationCannotBeApproved::full();
            }

            if (AccountManager::checkUsername($details['username'])) {
                throw RegistrationCannotBeApproved::usernameTaken($details['username']);
            }

            if (AccountManager::checkEmail($registration->email)) {
                throw RegistrationCannotBeApproved::emailTaken($registration->email);
            }

            return (new RegisteredUserCreator($organization))->create($registration->email, $details, $this->locale(), $registration);
        } finally {
            $lock->release();
        }
    }

    /**
     * Says no: the registration is dropped and the person is told, so they are not left waiting.
     *
     * @throws RegistrationCannotBeApproved when it was answered already
     */
    public function reject(OrgUserRegistration $registration): void
    {
        $registration = $this->current($registration);
        $email = $registration->email;

        $registration->delete();

        try {
            (new AnonymousNotifiable)
                ->route('mail', $email)
                ->notify((new OrgRegistrationRejected($this->organization->name))->locale($this->locale()));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The registration as it is now, if it still waits for an answer. It may have been answered by
     * another administrator, or have run out, since whoever is answering looked at it.
     */
    private function current(OrgUserRegistration $registration): OrgUserRegistration
    {
        $current = OrgUserRegistration::where('organization_id', $this->organization->id)
            ->where('id', $registration->id)
            ->first();

        if (! $current || ! $current->isAwaitingApproval() || $current->isExpired()) {
            throw RegistrationCannotBeApproved::gone();
        }

        return $current;
    }

    /**
     * The account does not depend on anyone being told, so a problem here is reported and nothing more.
     */
    private function tellAdmins(OrgUserRegistration $registration): void
    {
        try {
            $details = $registration->details;

            $this->organization->notifyAdmins(new OrgRegistrationNeedsApproval(
                $this->organization->name,
                trim($details['first_name'].' '.$details['last_name']),
                $registration->email,
                collect($this->organization->selfRegistrationAppSummaries())->pluck('name')->implode(', '),
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The language of what is sent to someone who has not signed in: their organization's, which is the
     * control panel's when it has not set one.
     */
    private function locale(): string
    {
        return $this->organization->default_locale ?: Organization::systemDefaultLocale();
    }
}
