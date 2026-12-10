<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The "your scheduled report is ready" mail (task 2.07).
 *
 * It carries a signed link that only the named recipient can use, instead of attaching the file:
 * nothing is sent by mail that the recipient could not already download, and the link stops working
 * when the file expires or when that person loses access.
 */
class AnalyticsReportReady extends Notification
{
    public function __construct(
        private string $report,
        private string $period,
        private string $format,
        private string $url
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Google Analytics report is ready')
            ->greeting('Hello '.$notifiable->name)
            ->line('The '.$this->report.' report for '.$this->period.' is ready as '.strtoupper($this->format).'.')
            ->action('Download the report', $this->url)
            ->line('The link works for you only and expires after seven days. The download needs you to be signed in and to still have access to website and app analytics.');
    }
}
