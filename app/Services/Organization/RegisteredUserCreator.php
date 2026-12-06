<?php

namespace App\Services\Organization;

use App\Events\Users\DeletingUser;
use App\Events\Users\UserCreated as UserCreatedEvent;
use App\Events\Users\UserDeleted;
use App\Exceptions\RegisteredUserNotCreated;
use App\NewUserCode;
use App\Notifications\OrgRegistrationComplete;
use App\Organization;
use App\OrgUserRegistration;
use App\SuborgUser;
use App\Support\AccountManager\UserManager;
use App\Support\Facades\AccountManager;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Makes the account of someone who registered themselves, and takes it away again if that fails. It is
 * the one place this is done, whether the account is made as soon as the address is verified or after
 * an administrator has said yes.
 *
 * It does not check that the account is allowed (the plan has room, the name and address are free):
 * the caller does that, under the same lock that this is called under.
 */
class RegisteredUserCreator
{
    public function __construct(private Organization $organization) {}

    /**
     * Makes the account, in the order that leaves the least to undo: the email that tells the person
     * about it goes last, and the registration is only used up once everything else has worked. When a
     * step fails, whatever was made is taken away again and the registration still stands, so trying
     * again is all that is needed and nothing is left half-made.
     *
     * @param  array{username: string, first_name: string, last_name: string, phone_number?: ?string}  $details
     * @param  string  $locale  the language of the email that welcomes them
     * @param  OrgUserRegistration|null  $registration  used up once the account exists
     * @return NewUserCode the one that sets their password
     *
     * @throws RegisteredUserNotCreated when it failed; nothing is left behind
     */
    public function create(string $email, array $details, string $locale, ?OrgUserRegistration $registration = null): NewUserCode
    {
        $organization = $this->organization;
        $username = $details['username'];
        $started = now()->startOfSecond();
        $user = $code = $suborg_user = null;
        $announced = false;

        try {
            $user = AccountManager::users($organization)->add([
                'username' => $username,
                'first_name' => $details['first_name'],
                'last_name' => $details['last_name'],
                'name' => $details['first_name'].' '.$details['last_name'],
                'email' => $email,
                'password' => Str::password(20, true, true, false, false),
                'phone_number' => $details['phone_number'] ?? null,
            ]);
            $user->addToDefaultUserGroups($organization->selfRegistrationApps());
            $user->permissions()->updateUserAccessType();

            $code = new NewUserCode;
            $code->organization()->associate($organization);
            $code->generate($user->attribute('username'));
            $code->status = 'pending';
            $code->expires_at = now()->addHours(NewUserCode::LIFETIME_HOURS);
            $code->save();

            if ($organization->parent_organization_id) {
                $suborg_user = new SuborgUser;
                $suborg_user->organization()->associate($organization);
                $suborg_user->username = $username;
                $suborg_user->save();
            }

            $announced = true;
            event(new UserCreatedEvent($user));

            $user->notify((new OrgRegistrationComplete($user, $code->code))->locale($locale));
            $code->status = 'sent';
            $code->save();

            $registration?->delete();
        } catch (Throwable $e) {
            report($e);
            $this->undo($username, $started, $user, $code, $suborg_user, $announced);

            throw new RegisteredUserNotCreated('Could not make the account of '.$username, previous: $e);
        }

        return $code;
    }

    /**
     * Takes away what create made before it failed. Each part is tried whatever happens to the
     * others, and what goes wrong is reported, since there is nobody to show it to.
     */
    private function undo(string $username, Carbon $started, ?UserManager $user, ?NewUserCode $code, ?SuborgUser $suborg_user, bool $announced): void
    {
        $organization = $this->organization;

        $attempt = function (callable $step): void {
            try {
                $step();
            } catch (Throwable $e) {
                report($e);
            }
        };

        $attempt(fn () => $suborg_user?->delete());
        $attempt(fn () => $code?->delete());

        // add() can fail after the user exists. Nobody had this username a moment ago (it was checked
        // under the lock), so one that is there now is the one that was being made
        $attempt(function () use (&$user, $organization, $username) {
            $found = $user ?? AccountManager::users($organization)->find($username);

            if ($found instanceof UserManager) {
                $user = $found;
            }
        });

        if ($user) {
            // Whatever listened to the user being created is told they are gone, as when an administrator
            // removes someone
            if ($announced) {
                $attempt(fn () => event(new DeletingUser($user)));
            }
            $attempt(fn () => $user->delete());
            if ($announced) {
                $attempt(fn () => event(new UserDeleted($organization)));
            }
        }

        // The database account manager only soft-deletes, which would keep the username and address taken
        $attempt(fn () => User::withTrashed()
            ->where('username', $username)
            ->where('organization_id', $organization->id)
            ->where('deleted_at', '>=', $started)
            ->forceDelete());
    }
}
