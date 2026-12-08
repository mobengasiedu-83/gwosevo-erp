<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $title,
        private readonly ?string $description,
        private readonly ?string $dueAt,
        private readonly int $organizationId,
        private readonly string $url,
        private readonly string $eventKey,
        private readonly string $assignmentContext,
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
            'title' => 'A task was assigned to you',
            'body' => $this->title,
            'url' => $this->url,
            'event_key' => $this->eventKey,
            'organization_id' => $this->organizationId,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('A task was assigned to you: '.$this->title)
            ->greeting('Hello '.$notifiable->name)
            ->line('You have been assigned a task in '.$this->assignmentContext.'.')
            ->line('Task: '.$this->title);

        if (filled($this->description)) {
            $mail->line('Details: '.$this->description);
        }

        if (filled($this->dueAt)) {
            $mail->line('Due: '.$this->dueAt);
        }

        return $mail->action('View your task', $this->url);
    }
}
