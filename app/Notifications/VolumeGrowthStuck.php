<?php

namespace App\Notifications;

use App\AppInstance;
use App\Channels\PanelChannel;
use App\Support\Volumes\Volumes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the admins that a volume is low on space and was not grown: its app is as big as the subscription allows,
 * or the cluster would not grow the claim (docs/volume-sizing-plan.md).
 */
class VolumeGrowthStuck extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $reason  `at_ceiling` or `refused`
     */
    public function __construct(public AppInstance $app_instance, public string $volume, public string $reason) {}

    /**
     * @param  mixed  $notifiable
     * @return array<int, string>
     */
    public function via($notifiable)
    {
        return [PanelChannel::class, 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('messages.notification.volume_growth_stuck', $this->replacements()))
            ->line(__("messages.notification.volume_growth_{$this->reason}_notice", $this->replacements()))
            ->action(__('messages.notification.view_app'), url($this->url()));
    }

    /**
     * @param  mixed  $notifiable
     * @return array<int, mixed>
     */
    public function toArray($notifiable)
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    public function toPanel(): array
    {
        return [
            'title' => __('messages.notification.volume_growth_stuck', $this->replacements()),
            'message' => __("messages.notification.volume_growth_{$this->reason}_notice", $this->replacements()),
            'url' => $this->url(),
        ];
    }

    private function url(): string
    {
        return "/admin/organizations/{$this->app_instance->organization_id}/apps/{$this->app_instance->id}/edit";
    }

    /**
     * @return array<string, string>
     */
    private function replacements(): array
    {
        $volumes = Volumes::for($this->app_instance);

        return [
            'app' => (string) $this->app_instance->label,
            'organization' => (string) $this->app_instance->organization?->name,
            'volume' => $volumes->has($this->volume) ? __($volumes->get($this->volume)->label()) : $this->volume,
        ];
    }
}
