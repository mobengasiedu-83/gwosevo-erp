<?php

namespace App\Jobs;

use App\Domain\Integrations\GoogleAnalyticsReportingService;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsReportExport;
use App\Support\AnalyticsExportWriter;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Build one export file on the queue (task 2.06).
 *
 * The file is written from the figures the screens already render, into private storage, and the row
 * is only marked completed once the bytes are on disk. A queued export therefore never shows a
 * half-written file, and the download route refuses anything that is not completed, not expired and
 * still present. Large exports are always queued: the request that asked for one returns immediately
 * with its export reference.
 */
class ExportReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $exportId) {}

    public function handle(GoogleAnalyticsReportingService $reporting): void
    {
        $export = GoogleAnalyticsReportExport::query()->find($this->exportId);
        if ($export === null || in_array($export->status, ['completed', 'failed', 'expired'], true)) {
            return;
        }

        $export->forceFill(['status' => 'running'])->save();

        try {
            [$contents, $rows] = $this->contents($export, $reporting);
            $path = 'analytics/exports/'.$export->organization_id.'/'
                .$export->id.'-'.Str::lower(Str::random(12)).'.'.$export->format;
            Storage::disk('local')->put($path, $contents);

            $export->forceFill([
                'status' => 'completed',
                'storage_path' => $path,
                'size_bytes' => strlen($contents),
                'rows' => $rows,
                'error_message' => null,
                'completed_at' => now(),
                'expires_at' => now()->addDays(GoogleAnalyticsReportExport::RETENTION_DAYS),
            ])->save();

            Log::channel('integrations')->info('Google Analytics export written.', [
                'organization_id' => (int) $export->organization_id,
                'export_id' => (int) $export->id,
                'report' => $export->report,
                'format' => $export->format,
                'bytes' => strlen($contents),
            ]);
        } catch (Throwable $exception) {
            $export->forceFill([
                'status' => 'failed',
                'error_message' => mb_substr($exception->getMessage() ?: $exception::class, 0, 255),
            ])->save();

            Log::channel('integrations')->warning('Google Analytics export failed.', [
                'organization_id' => (int) $export->organization_id,
                'export_id' => (int) $export->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** @return array{0: string, 1: int} the file contents and the number of stored rows it contains */
    private function contents(GoogleAnalyticsReportExport $export, GoogleAnalyticsReportingService $reporting): array
    {
        $filters = (array) ($export->filters ?? []);
        $to = CarbonImmutable::parse((string) ($filters['to'] ?? now()->subDay()->toDateString()))->startOfDay();
        $from = CarbonImmutable::parse((string) ($filters['from'] ?? $to->subDays(27)->toDateString()))->startOfDay();

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', (int) $export->organization_id)
            ->where('is_active', true)
            ->when(filled($filters['connection'] ?? null), fn ($query) => $query->whereKey((int) $filters['connection']))
            ->when(filled($filters['platform'] ?? null), fn ($query) => $query->whereIn('platform', [$filters['platform'], 'both']))
            ->orderBy('property_id')
            ->get();

        if ($connections->isEmpty()) {
            throw new \RuntimeException('No enabled Google Analytics property matches this export, so there is nothing to write.');
        }

        $board = $reporting->board(
            (int) $export->organization_id,
            $connections,
            $reporting->tab((string) $export->report),
            $from,
            $to,
            (string) ($filters['channel'] ?? ''),
        );

        $writer = new AnalyticsExportWriter($board);
        $rows = 0;
        foreach ((array) ($board['blocks'] ?? []) as $block) {
            $rows += count((array) ($block['rows'] ?? []));
            $rows += ($block['totals'] ?? null) === null ? 0 : 1;
        }

        $contents = match ($export->format) {
            'xlsx' => $writer->xlsx(),
            'pdf' => $writer->pdf(),
            default => $writer->csv(),
        };

        return [$contents, $rows];
    }
}
