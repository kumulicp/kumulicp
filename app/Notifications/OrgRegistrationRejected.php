<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone who registered that the organization did not approve it. Sent to an address, since there
 * is no account.
 */
class OrgRegistrationRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $organizationName) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('messages.notification.org_registration.rejected_subject', ['org' => $this->organizationName]))
            ->greeting(__('messages.notification.org_registration.greeting'))
            ->line(__('messages.notification.org_registration.rejected_line1', ['org' => $this->organizationName]))
            ->line(__('messages.notification.org_registration.rejected_line2'));
    }
}
