<?php

namespace App\Notifications;

use App\Channels\PanelChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an organization's administrators that someone registered and is waiting for them to say yes.
 * Only plain strings are carried, so what is queued is small and does not depend on the registration
 * still being there when it is sent.
 */
class OrgRegistrationNeedsApproval extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $organizationName,
        public string $name,
        public string $email,
        public string $apps,
    ) {}

    public function via($notifiable): array
    {
        return [PanelChannel::class, 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->line($this->message());

        if ($this->apps !== '') {
            $mail->line(__('messages.notification.org_registration_approval.apps', ['app_list' => $this->apps]));
        }

        return $mail->action(__('messages.notification.org_registration_approval.action'), url('/settings/registration'))
            ->line(__('messages.notification.org_registration_approval.expiry', ['days' => (int) config('registration.approval_days')]));
    }

    public function toPanel(): array
    {
        return ['title' => $this->title(), 'message' => $this->message()];
    }

    private function title(): string
    {
        return __('messages.notification.org_registration_approval.subject', ['name' => $this->name]);
    }

    private function message(): string
    {
        return __('messages.notification.org_registration_approval.line1', ['name' => $this->name, 'email' => $this->email, 'org' => $this->organizationName]);
    }
}
