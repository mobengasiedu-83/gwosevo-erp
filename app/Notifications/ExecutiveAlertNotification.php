<?php

namespace App\Notifications;

use App\Domain\Marketing\ExecutiveKpiService;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tell the responsible team that an executive alert fired.
 *
 * The mail names the window, the observed value, the baseline and the sample size, so a reader can see
 * why it exists. Nothing here changes a campaign, a budget or a customer record: an alert is a message
 * for a person to act on, not an autonomous action.
 */
class ExecutiveAlertNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly AlertEvent $event, private readonly AlertRule $rule) {}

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
            'title' => 'Executive alert: '.$this->rule->name,
            'body' => $this->summary(),
            'url' => route('marketing.intelligence.index', ['tab' => 'alerts']),
            'organization_id' => (int) $this->event->organization_id,
            'alert_event_id' => (int) $this->event->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Executive alert: '.$this->rule->name)
            ->greeting('Hello '.$notifiable->name)
            ->line($this->summary())
            ->line('Window: '.$this->event->window_start?->toDateString().' to '.$this->event->window_end?->toDateString())
            ->line('Observed '.$this->metricLabel().': '.$this->number($this->event->observed_value))
            ->line('Baseline: '.($this->event->baseline_value === null ? 'not applicable' : $this->number($this->event->baseline_value)))
            ->line('Sample volume: '.number_format((int) $this->event->sample_volume))
            ->line('Responsible team: '.($this->event->team ?: 'not assigned'))
            ->action('Open the executive alerts', route('marketing.intelligence.index', ['tab' => 'alerts']))
            ->line('This alert is informational only. The ERP never changes a campaign, budget or customer record on its own, so review the figures before acting.');
    }

    private function summary(): string
    {
        $change = $this->event->change_percent === null
            ? ''
            : ' ('.number_format((float) $this->event->change_percent, 1).'% against the previous window)';

        return $this->rule->name.' crossed its '.rtrim(rtrim(number_format((float) $this->rule->threshold, 2), '0'), '.').'% '
            .$this->rule->direction.' threshold for '.$this->metricLabel().$change.'.';
    }

    private function metricLabel(): string
    {
        return (string) (ExecutiveKpiService::METRICS[$this->event->metric]['label']
            ?? ucfirst(str_replace('_', ' ', (string) $this->event->metric)));
    }

    private function number(mixed $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 2);
    }
}
