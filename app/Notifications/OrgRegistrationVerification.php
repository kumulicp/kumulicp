<?php

namespace App\Notifications;

use App\Organization;
use App\OrgUserRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrgRegistrationVerification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * The token is the one in the link, as a string. A queued notification is rebuilt from the database
     * when it is sent, and a registration found there has only the hash of it.
     */
    public function __construct(
        public Organization $organization,
        public string $token
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = route('public.org.register.verify', ['organization' => $this->organization->slug, 'token' => $this->token]);

        // What registering gives access to, read when the email is sent: the apps are the organization's to change
        $apps = collect($this->organization->selfRegistrationAppSummaries())->pluck('name')->implode(', ');

        $mail = (new MailMessage)
            ->subject(__('messages.notification.org_registration.subject', ['org' => $this->organization->name]))
            ->greeting(__('messages.notification.org_registration.greeting'))
            ->line(__('messages.notification.org_registration.line1', ['org' => $this->organization->name]));

        if ($apps !== '') {
            $mail->line(__('messages.notification.org_registration.verify_apps', ['app_list' => $apps]));
        }

        return $mail
            ->action(__('messages.notification.org_registration.action'), $url)
            ->line(__('messages.notification.org_registration.line2'))
            ->line(__('messages.notification.org_registration.expiry', ['time' => OrgUserRegistration::lifetimeForHumans()]));
    }
}
