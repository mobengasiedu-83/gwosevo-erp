<?php

namespace App\Jobs;

use App\Models\GoogleAnalyticsReportExport;
use App\Models\GoogleAnalyticsReportSchedule;
use App\Models\User;
use App\Notifications\AnalyticsReportReady;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Mail a finished scheduled export to the people who may still receive it (task 2.07).
 *
 * Recipients are resolved here, at delivery, and not when the schedule was saved: deactivating an
 * account, removing an organization membership, withdrawing the analytics permission or deleting the
 * user all stop the mail. A recipient the module can no longer vouch for silently receives nothing.
 */
class DeliverAnalyticsExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $exportId, public int $scheduleId) {}

    public function handle(): void
    {
        $export = GoogleAnalyticsReportExport::query()->find($this->exportId);
        $schedule = GoogleAnalyticsReportSchedule::query()->find($this->scheduleId);

        if ($export === null || $schedule === null || $export->status !== 'completed' || $export->storage_path === null) {
            return;
        }

        $recipients = $this->recipients($schedule);
        if ($recipients->isEmpty()) {
            $schedule->forceFill(['last_error' => 'No recipient still has access to this report, so nothing was sent.'])->save();

            Log::channel('integrations')->warning('Google Analytics scheduled delivery had no authorised recipient.', [
                'organization_id' => (int) $schedule->organization_id,
                'schedule_id' => (int) $schedule->id,
                'export_id' => (int) $export->id,
            ]);

            return;
        }

        $filters = (array) ($export->filters ?? []);
        $period = (string) ($filters['from'] ?? '').' to '.(string) ($filters['to'] ?? '');

        foreach ($recipients as $recipient) {
            $url = URL::temporarySignedRoute(
                'marketing.analytics.exports.recipient',
                now()->addDays(GoogleAnalyticsReportExport::RETENTION_DAYS),
                ['export' => (int) $export->id, 'recipient' => (int) $recipient->id]
            );

            $recipient->notify(new AnalyticsReportReady(
                (string) $export->report,
                trim($period) === 'to' ? 'the stored period' : $period,
                (string) $export->format,
                $url
            ));
        }

        $schedule->forceFill(['last_sent_at' => now(), 'last_error' => null])->save();

        Log::channel('integrations')->info('Google Analytics scheduled report delivered.', [
            'organization_id' => (int) $schedule->organization_id,
            'schedule_id' => (int) $schedule->id,
            'export_id' => (int) $export->id,
            'recipients' => $recipients->count(),
        ]);
    }

    /**
     * The recipients who still exist, still belong to the organization and may still read analytics.
     *
     * @return Collection<int, User>
     */
    private function recipients(GoogleAnalyticsReportSchedule $schedule): Collection
    {
        $ids = collect((array) ($schedule->recipient_user_ids ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return new Collection;
        }

        return User::query()
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->whereHas('organizations', fn ($query) => $query->whereKey((int) $schedule->organization_id))
            ->get()
            ->filter(fn (User $user) => $user->isSuperAdmin() || $user->can('marketing.analytics.view'))
            ->values();
    }
}
