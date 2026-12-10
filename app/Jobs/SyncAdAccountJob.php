<?php

namespace App\Jobs;

use App\Domain\Integrations\AdvertisingSyncService;
use App\Domain\Integrations\ProviderRequestException;
use App\Models\AdAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One advertising account and two settled windows, read on the queue.
 *
 * The job is unique per account for a quarter of an hour, so two dispatches collapse into one. A
 * retryable provider answer is released with the provider's own wait instead of being tried in a tight
 * loop; a permanent answer is left to the account's stored error.
 */
class SyncAdAccountJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 240;

    public int $uniqueFor = 900;

    public function __construct(public int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(AdvertisingSyncService $sync): void
    {
        $account = AdAccount::query()->with('connection')->find($this->accountId);
        if (! $account || ! $account->is_active || ! $account->connection || ! $account->connection->is_active) {
            return;
        }

        try {
            $sync->syncAccount($account);
        } catch (ProviderRequestException $exception) {
            if ($exception->retryable() && $this->attempts() < $this->tries) {
                $this->release(min(600, $exception->retryAfter ?? 60));
            }
        }
    }
}
