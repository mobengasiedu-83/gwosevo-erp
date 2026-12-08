<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketAgentAssigned extends Notification
{
    use Queueable;

    public function __construct(private readonly Ticket $ticket) {}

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
            'title' => 'A support ticket was assigned to you',
            'body' => $this->ticket->reference.' · '.$this->ticket->subject,
            'url' => route('tickets.show', $this->ticket),
            'organization_id' => $this->ticket->organization_id,
            'ticket_id' => $this->ticket->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Ticket assigned to you: '.$this->ticket->reference)
            ->greeting('Hello '.$notifiable->name)
            ->line('A support ticket has been assigned to you.')
            ->line($this->ticket->reference.' · '.$this->ticket->subject)
            ->line('Priority: '.ucfirst($this->ticket->priority))
            ->action('View ticket', route('tickets.show', $this->ticket));
    }
}
