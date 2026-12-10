<?php

namespace App\Console\Commands;

use App\Domain\Integrations\AdvertisingSyncService;
use App\Jobs\SyncAdAccountJob;
use App\Models\AdAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Store the settled advertising window for every mapped Google Ads and Meta Ads account.
 *
 * Both providers restate their most recent day or two, so a daily run is enough and the window ends
 * two days ago. `--queue` hands each account to the queue instead of reading inline, which keeps one
 * slow provider from holding up the rest of the portfolio.
 */
class SyncAdvertising extends Command
{
    protected $signature = 'analytics:sync-ads
        {--account= : Sync one advertising account by internal ID}
        {--organization= : Only sync accounts of one organization ID}
        {--queue : Dispatch one job per account instead of reading inline}';

    protected $description = 'Store read-only Google Ads and Meta Ads daily figures for mapped accounts';

    public function handle(AdvertisingSyncService $sync): int
    {
        if (! Schema::hasTable('ad_accounts') || ! Schema::hasTable('ad_daily_facts')) {
            $this->warn('Advertising reporting tables are not installed.');

            return self::SUCCESS;
        }

        $accounts = AdAccount::query()
            ->where('is_active', true)
            ->when($this->option('account'), fn ($query) => $query->whereKey((int) $this->option('account')))
            ->when($this->option('organization'), fn ($query) => $query->where('organization_id', (int) $this->option('organization')))
            ->orderBy('organization_id')
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            $this->info('No advertising account is mapped for reporting.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('queue')) {
            foreach ($accounts as $account) {
                SyncAdAccountJob::dispatch((int) $account->id);
            }
            $this->info("Queued {$accounts->count()} advertising account sync(s).");

            return self::SUCCESS;
        }

        $stored = 0;
        $failed = 0;
        foreach ($accounts as $account) {
            try {
                $sync->syncAccount($account);
                $stored++;
            } catch (\Throwable $exception) {
                $failed++;
                $this->error('Account '.$account->displayName().': '.$exception->getMessage());
            }
        }

        $this->info("Stored {$stored} advertising account(s); {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
