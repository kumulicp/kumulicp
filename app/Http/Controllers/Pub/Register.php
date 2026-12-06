<?php

namespace App\Http\Controllers\Pub;

use App\Exceptions\RegisteredUserNotCreated;
use App\Http\Controllers\Controller;
use App\Notifications\OrgRegistrationExists;
use App\Notifications\OrgRegistrationVerification;
use App\Notifications\OrgUserSelfRegistered;
use App\Organization;
use App\OrgUserRegistration;
use App\Rules\UserNotExists;
use App\Services\Organization\RegisteredUserCreator;
use App\Services\Organization\RegistrationApprovals;
use App\Services\Organization\UserAllowance;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Organization as OrganizationFacade;
use App\Support\Facades\Settings as SettingsFacade;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class Register extends Controller
{
    public function show(Organization $organization)
    {
        $this->abortIfDisabled($organization);

        return inertia('Auth/OrgRegister', [
            'organization' => [
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'fullMessage' => $this->fullMessage($organization),
            'apps' => $organization->selfRegistrationAppSummaries(),
            'captchaProvider' => SettingsFacade::get('captcha_provider'),
            'captchaSiteKey' => SettingsFacade::get('captcha_site_key'),
        ]);
    }

    public function submit(Request $request, Organization $organization)
    {
        $this->abortIfDisabled($organization);

        $this->abortIfTooManyAttempts($request, $organization);

        if (SettingsFacade::get('captcha_provider')) {
            if (! $this->verifyCaptcha($request->input('captcha_token'))) {
                throw ValidationException::withMessages([
                    'email' => __('messages.org_registration.captcha_failed'),
                ]);
            }
        }

        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = $request->input('email');

        OrganizationFacade::setOrganization($organization);

        // No point sending a link that cannot be used. The same answer whatever the address is
        if (! (new UserAllowance($organization))->allowedFor($organization->selfRegistrationApps())) {
            return back()->withErrors(['email' => __('messages.org_registration.full')]);
        }

        return $this->sendLink($request, $organization, $email);
    }

    /**
     * A new link for someone whose link ran out, to the address it was sent to. The old link is the proof
     * that the address is theirs, so there is nothing to type, and it goes through the same limits and
     * gives the same answer as asking from the start. The captcha is not asked again for that reason.
     */
    public function renew(Request $request, Organization $organization, string $token)
    {
        $this->abortIfDisabled($organization);

        $registration = OrgUserRegistration::findByToken($organization, $token);

        if (! $registration) {
            return $this->invalidLink($organization);
        }

        // Still good: there is nothing to renew
        if (! $registration->isExpired()) {
            return redirect()->route('public.org.register.verify', ['organization' => $organization->slug, 'token' => $token]);
        }

        $this->abortIfTooManyAttempts($request, $organization);

        OrganizationFacade::setOrganization($organization);

        if (! (new UserAllowance($organization))->allowedFor($organization->selfRegistrationApps())) {
            return back()->withErrors(['email' => __('messages.org_registration.full')]);
        }

        return $this->sendLink($request, $organization, $registration->email);
    }

    /** The address that was asked about in this browser, if any. */
    private function pendingEmail(Request $request, Organization $organization): ?string
    {
        $email = $request->session()->get($this->pendingKey($organization));

        return is_string($email) && $email !== '' ? $email : null;
    }

    /** Where the address that was asked about is kept, for the page that says the email was sent. */
    private function pendingKey(Organization $organization): string
    {
        return 'org_register_email.'.$organization->slug;
    }

    private function cooldownKey(Organization $organization, string $email): string
    {
        return 'org-register-cooldown:'.$organization->id.':'.sha1(Str::lower($email));
    }

    /** Seconds before the same address can be sent the email again from the page: 0 when it can. */
    private function cooldownLeft(Organization $organization, string $email): int
    {
        $key = $this->cooldownKey($organization, $email);

        return RateLimiter::tooManyAttempts($key, 1) ? RateLimiter::availableIn($key) : 0;
    }

    private function ipKey(Request $request, Organization $organization): string
    {
        return 'org-register:'.$organization->slug.':'.$request->ip();
    }

    private function abortIfTooManyAttempts(Request $request, Organization $organization): void
    {
        $key = $this->ipKey($request, $organization);

        if (RateLimiter::tooManyAttempts($key, (int) config('registration.throttle.ip.attempts'))) {
            throw ValidationException::withMessages([
                'email' => __('messages.org_registration.too_many_attempts', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
    }

    /**
     * Emails an address what it needs, and gives the same answer whatever that was: check your email.
     */
    private function sendLink(Request $request, Organization $organization, string $email)
    {
        $pending = redirect()->route('public.org.register.pending', ['organization' => $organization->slug]);

        // What the page that follows shows and sends again, whatever happens below: it says the same
        // for every address
        $request->session()->put($this->pendingKey($organization), $email);

        // From here an email would go out, so this is the attempt that counts: not a mistyped address
        // or a failed captcha
        RateLimiter::hit($this->ipKey($request, $organization), (int) config('registration.throttle.ip.minutes') * 60);

        // One address cannot be mailed over and over, whoever asks. Over the limit the answer is the
        // same as ever and nothing is sent, so it does not show whether the address has an account
        $email_key = 'org-register-email:'.$organization->id.':'.sha1(Str::lower($email));
        if (RateLimiter::tooManyAttempts($email_key, (int) config('registration.throttle.email.attempts'))) {
            return $pending;
        }
        RateLimiter::hit($email_key, (int) config('registration.throttle.email.minutes') * 60);
        RateLimiter::hit($this->cooldownKey($organization, $email), (int) config('registration.resend_cooldown_seconds'));

        // What the email says is what differs, so only the owner of the address finds out whether it
        // has an account
        if (AccountManager::checkEmail($email)) {
            (new AnonymousNotifiable)
                ->route('mail', $email)
                ->notify((new OrgRegistrationExists($organization))->locale($this->locale($organization)));
        } else {
            $registration = OrgUserRegistration::generate($organization, $email);

            (new AnonymousNotifiable)
                ->route('mail', $email)
                ->notify((new OrgRegistrationVerification($organization, $registration->plainToken))->locale($this->locale($organization)));
        }

        return $pending;
    }

    public function pending(Request $request, Organization $organization)
    {
        $this->abortIfDisabled($organization);

        $email = $this->pendingEmail($request, $organization);

        return inertia('Auth/OrgRegisterPending', [
            'organization' => [
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            // The address typed a moment ago, so a typo is seen and not searched for in an inbox
            'email' => $email,
            'lifetime' => OrgUserRegistration::lifetimeForHumans(),
            'cooldown' => $email ? $this->cooldownLeft($organization, $email) : 0,
        ]);
    }

    /**
     * What someone is told once their details are in and an administrator has yet to say yes. It says the
     * same to everyone, so it needs nothing of the registration and cannot be used to look one up.
     */
    public function awaiting(Organization $organization)
    {
        $this->abortIfDisabled($organization);

        return inertia('Auth/OrgRegisterAwaiting', [
            'organization' => [
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'days' => (int) config('registration.approval_days'),
        ]);
    }

    /**
     * The same email again, from the page that says it was sent. It goes to the address that was typed
     * there, through the limits of any other request for a link, and no sooner than the cooldown.
     */
    public function resend(Request $request, Organization $organization)
    {
        $this->abortIfDisabled($organization);

        $email = $this->pendingEmail($request, $organization);

        // Nothing was asked for in this browser: the start is where to ask
        if (! $email) {
            return redirect()->route('public.org.register', ['organization' => $organization->slug]);
        }

        $pending = redirect()->route('public.org.register.pending', ['organization' => $organization->slug]);

        if ($this->cooldownLeft($organization, $email) > 0) {
            return $pending;
        }

        $this->abortIfTooManyAttempts($request, $organization);

        OrganizationFacade::setOrganization($organization);

        if (! (new UserAllowance($organization))->allowedFor($organization->selfRegistrationApps())) {
            return back()->withErrors(['email' => __('messages.org_registration.full')]);
        }

        return $this->sendLink($request, $organization, $email);
    }

    public function verify(Organization $organization, string $token)
    {
        $this->abortIfDisabled($organization);

        $registration = OrgUserRegistration::findByToken($organization, $token);

        // Not one we know: never made, used already, or so long ago that it was cleared away
        if (! $registration) {
            return $this->invalidLink($organization);
        }

        // Already used, and waiting for an administrator: the link has nothing left to do but say so
        if ($registration->isAwaitingApproval() && ! $registration->isExpired()) {
            return redirect()->route('public.org.register.awaiting', ['organization' => $organization->slug]);
        }

        // One that ran out a little while ago: say so, and offer a new one to the same address
        if ($registration->isExpired()) {
            return inertia('Auth/OrgRegisterExpired', [
                'organization' => [
                    'name' => $organization->name,
                    'slug' => $organization->slug,
                ],
                'token' => $token,
                'email' => $this->maskEmail($registration->email),
            ]);
        }

        return inertia('Auth/OrgRegisterComplete', [
            'organization' => [
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'fullMessage' => $this->fullMessage($organization),
            'token' => $token,
            'email' => $registration->email,
        ]);
    }

    public function complete(Request $request, Organization $organization, string $token)
    {
        $this->abortIfDisabled($organization);

        // A first look, to turn away a dead link before anything else is done. It is looked at again
        // under the lock below, which is the one that counts
        $first_look = OrgUserRegistration::findByToken($organization, $token);
        if (! $first_look) {
            return $this->invalidLink($organization);
        }

        // Details were typed in on this link already and an administrator has yet to answer: it is not
        // a link that makes an account, whoever opens it again
        if ($first_look->isAwaitingApproval()) {
            return redirect()->route('public.org.register.verify', ['organization' => $organization->slug, 'token' => $token]);
        }

        // It ran out while the form was open: the page it leads to says so and offers a new one
        if ($first_look->isExpired()) {
            return redirect()->route('public.org.register.verify', ['organization' => $organization->slug, 'token' => $token]);
        }

        OrganizationFacade::setOrganization($organization);

        $request->validate([
            'username' => ['required', 'alpha_num', 'lowercase', 'max:100', new UserNotExists],
            'first_name' => ['required', 'max:100'],
            'last_name' => ['required', 'max:100'],
            'phone_number' => ['nullable', 'max:30'],
        ]);

        // The lock the administrator's add-user uses, so that two people registering at once, or one
        // registering while an administrator adds someone, cannot both take the last place
        $lock = Cache::lock('add-user-'.$organization->id, 30);
        $lock->block(10);

        try {
            // Everything is checked again now that nobody else is between the check and the account: a
            // request that waited for the lock may have used this link, or taken this name, meanwhile
            $registration = $this->findRegistration($organization, $token);
            if (! $registration) {
                return $this->invalidLink($organization);
            }

            if (! (new UserAllowance($organization))->allowedFor($organization->selfRegistrationApps())) {
                return back()->withErrors(['limit' => __('messages.org_registration.full')]);
            }

            if (AccountManager::checkUsername($request->input('username'))) {
                return back()->withErrors(['username' => __('messages.rule.user_exists', ['attribute' => 'username'])]);
            }

            // Someone else has an account with this address now, so this link has nothing left to do
            if (AccountManager::checkEmail($registration->email)) {
                $registration->delete();

                return redirect()
                    ->route('public.org.register', ['organization' => $organization->slug])
                    ->withErrors(['email' => __('messages.rule.email_address_exists')]);
            }

            // The organization says yes to each person: the details are kept for an administrator, and the
            // account is made only when one approves it
            if ($organization->setting('registration.require_approval')) {
                return $this->submitForApproval($request, $organization, $registration);
            }

            return $this->createUser($request, $organization, $registration);
        } finally {
            $lock->release();
        }
    }

    /**
     * Keeps what was typed in for the administrators (see RegistrationApprovals). Someone who is already
     * waiting keeps their place, so asking again does not put a second one in the queue.
     */
    private function submitForApproval(Request $request, Organization $organization, OrgUserRegistration $registration)
    {
        $waiting = OrgUserRegistration::query()
            ->where('organization_id', $organization->id)
            ->where('email', $registration->email)
            ->where('status', OrgUserRegistration::AWAITING_APPROVAL)
            ->where('expires_at', '>', now())
            ->exists();

        if ($waiting) {
            $registration->delete();
        } else {
            (new RegistrationApprovals($organization))->submit(
                $registration,
                $request->only(['username', 'first_name', 'last_name', 'phone_number']),
            );
        }

        return redirect()->route('public.org.register.awaiting', ['organization' => $organization->slug]);
    }

    /**
     * Makes the account for what was typed in on the verified link (see RegisteredUserCreator). When
     * that fails nothing is left behind and the link still works, so trying again is all that is needed.
     */
    private function createUser(Request $request, Organization $organization, OrgUserRegistration $registration)
    {
        try {
            $code = (new RegisteredUserCreator($organization))->create(
                $registration->email,
                $request->only(['username', 'first_name', 'last_name', 'phone_number']),
                $this->locale($organization),
                $registration,
            );
        } catch (RegisteredUserNotCreated) {
            return back()->withErrors(['registration' => __('messages.org_registration.failed')]);
        }

        $this->tellAdmins($organization, $registration->email, $request);

        return redirect()->route('public.password.set', ['code' => $code->code]);
    }

    /**
     * Tells the administrators about the new account, when the organization asked to be told. This is
     * after everything that can fail has worked: the account exists whether or not anyone can be told,
     * so a problem here is reported but never undoes the registration.
     */
    private function tellAdmins(Organization $organization, string $email, Request $request): void
    {
        if (! $organization->setting('registration.notify_admins')) {
            return;
        }

        try {
            $organization->notifyAdmins(new OrgUserSelfRegistered(
                $organization->name,
                (string) $request->input('username'),
                trim($request->input('first_name').' '.$request->input('last_name')),
                $email,
                collect($organization->selfRegistrationAppSummaries())->pluck('name')->implode(', '),
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Enough of the address to know it, not enough to learn it: the first letter and the domain.
     */
    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 1).'***@'.$domain;
    }

    private function findRegistration(Organization $organization, string $token): ?OrgUserRegistration
    {
        $registration = OrgUserRegistration::findByToken($organization, $token);

        return $registration && $registration->status === OrgUserRegistration::PENDING && ! $registration->isExpired() ? $registration : null;
    }

    private function invalidLink(Organization $organization)
    {
        return redirect()
            ->route('public.org.register', ['organization' => $organization->slug])
            ->withErrors(['email' => __('messages.org_registration.token_invalid')]);
    }

    private function verifyCaptcha(?string $token): bool
    {
        if (! $token) {
            return false;
        }

        $provider = SettingsFacade::get('captcha_provider');
        $url = $provider === 'turnstile'
            ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            : 'https://hcaptcha.com/siteverify';

        $response = Http::asForm()->post($url, [
            'secret' => SettingsFacade::get('captcha_secret_key'),
            'response' => $token,
        ]);

        return $response->json('success') === true;
    }

    /**
     * Why registering would fail right now, so the pages can say so before someone fills them in, not
     * after. Null while there is room. Submitting still checks, since the last place can go in between.
     */
    private function fullMessage(Organization $organization): ?string
    {
        OrganizationFacade::setOrganization($organization);

        return (new UserAllowance($organization))->allowedFor($organization->selfRegistrationApps()) ? null : __('messages.org_registration.full');
    }

    /**
     * The language of what is sent to someone who has not signed in: their organization's, which is
     * the control panel's when it has not set one.
     */
    private function locale(Organization $organization): string
    {
        return $organization->default_locale ?: Organization::systemDefaultLocale();
    }

    /**
     * Registration being closed is answered before a request gets here, by EnsureRegistrationOpen on the
     * routes: with a page that says so. This stays as the last word, should a route ever not have it.
     */
    private function abortIfDisabled(Organization $organization): void
    {
        if ($organization->status === 'deactivated' || ! $organization->hasSelfRegistrationEnabled()) {
            abort(404);
        }
    }
}
