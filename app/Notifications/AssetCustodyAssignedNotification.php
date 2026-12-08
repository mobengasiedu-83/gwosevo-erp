<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Custody handovers are a handshake: the assignee receives the full asset
 * details by email and must sign in to accept the asset before custody counts
 * as confirmed.
 */
class AssetCustodyAssignedNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, string>  $details  Human readable asset detail lines.
     */
    public function __construct(
        private readonly string $assetTag,
        private readonly string $assetName,
        private readonly array $details,
        private readonly string $organizationName,
        private readonly string $acceptUrl,
        private readonly int $organizationId,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (filled($notifiable->email ?? null)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'An asset was assigned to you',
            'body' => $this->assetTag.' — '.$this->assetName.' is in your custody. Sign in and accept it to confirm the handover.',
            'url' => $this->acceptUrl,
            'event_key' => 'procurement.asset.assigned',
            'organization_id' => $this->organizationId,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Asset assigned to you: '.$this->assetTag.' '.$this->assetName)
            ->greeting('Hello '.$notifiable->name)
            ->line($this->organizationName.' has placed the asset below under your custody.')
            ->line('Asset tag: '.$this->assetTag)
            ->line('Asset: '.$this->assetName);

        foreach ($this->details as $label => $value) {
            $mail->line($label.': '.$value);
        }

        return $mail
            ->action('Sign in to accept the asset', $this->acceptUrl)
            ->line('Custody stays pending in the ERP until you sign in and accept this asset. If the details are wrong or you did not receive the item, contact the asset administrator.');
    }
}
