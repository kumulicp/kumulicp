<?php

namespace App\Notifications;

use App\Channels\PanelChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an organization's administrators that someone made an account for themselves through the
 * registration link. Only plain strings are carried, so what is queued is small and the notification
 * does not depend on the person still being there when it is sent.
 */
class OrgUserSelfRegistered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $organizationName,
        public string $username,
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
            ->line(__('messages.notification.org_user_registered.line1', ['name' => $this->name, 'email' => $this->email, 'org' => $this->organizationName]))
            ->line(__('messages.notification.org_user_registered.username', ['username' => $this->username]));

        if ($this->apps !== '') {
            $mail->line(__('messages.notification.org_user_registered.apps', ['app_list' => $this->apps]));
        }

        return $mail->action(__('messages.notification.org_user_registered.action'), $this->url())
            ->line(__('messages.notification.org_user_registered.turn_off'));
    }

    public function toPanel(): array
    {
        return [
            'title' => $this->title(),
            'message' => __('messages.notification.org_user_registered.line1', ['name' => $this->name, 'email' => $this->email, 'org' => $this->organizationName]),
        ];
    }

    private function title(): string
    {
        return __('messages.notification.org_user_registered.subject', ['name' => $this->name]);
    }

    private function url(): string
    {
        return url('/users/'.$this->username);
    }
}
