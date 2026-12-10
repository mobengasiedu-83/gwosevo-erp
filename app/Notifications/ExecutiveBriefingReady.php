<?php

namespace App\Notifications;

use App\Models\ExecutiveBriefing;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The scheduled executive briefing mail.
 *
 * The mail carries a signed link rather than the figures themselves, so only the named recipient can
 * open it and only while they still have the executive permission. The recipient can also stop the
 * mail from inside the briefing without losing access to the board.
 */
class ExecutiveBriefingReady extends Notification
{
    public function __construct(
        private readonly ExecutiveBriefing $briefing,
        private readonly array $period,
        private readonly string $url
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Executive briefing — '.$this->period['label'])
            ->greeting('Hello '.$notifiable->name)
            ->line('The executive briefing for '.$this->period['label'].' is ready.')
            ->line('Scope: '.$this->briefing->scopeLabel().' · Period: '.$this->period['from'].' to '.$this->period['to'])
            ->action('Open the briefing', $this->url)
            ->line('The link is signed for you and expires after fourteen days. Opening it also needs the executive view permission.')
            ->line('You can stop these emails from the briefing page without losing your access to the dashboard.');
    }
}
