<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An administrator said yes to a registration that can no longer become an account. The message says why,
 * for the administrator, in the language in use. The registration is left as it was: they can say no to it.
 */
class RegistrationCannotBeApproved extends RuntimeException
{
    /** It was already answered, has run out, or never was */
    public static function gone(): self
    {
        return new self(__('messages.org_registration.approval_gone'));
    }

    /** The plan has no room for another user of that kind */
    public static function full(): self
    {
        return new self(__('messages.org_registration.full_admin'));
    }

    public static function usernameTaken(string $username): self
    {
        return new self(__('messages.org_registration.approval_username_taken', ['username' => $username]));
    }

    public static function emailTaken(string $email): self
    {
        return new self(__('messages.org_registration.approval_email_taken', ['email' => $email]));
    }
}
