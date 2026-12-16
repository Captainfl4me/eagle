<?php

namespace App\Jobs;

use App\Models\BankAccount;
use App\Services\BankSyncService;
use App\Services\WoobException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Syncs one bank account in the background (DB-backed queue).
 *
 * Only the account id is queued: serializing the model would put its
 * decrypted credentials into the jobs table payload.
 *
 * Progress is tracked on the bank_accounts row (sync_status/sync_result)
 * and displayed live on the profile page.
 */
class SyncBankAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    // woob calls are capped by WOOB_TIMEOUT (default 180s): give the worker room.
    public $timeout = 300;

    public function __construct(
        public int $accountId,
    ) {}

    public function handle(BankSyncService $service): void
    {
        $account = BankAccount::find($this->accountId);
        if (! $account) {
            return;
        }

        $account->update(['sync_status' => 'running', 'sync_result' => 'contacting your bank…']);

        try {
            $result = $service->syncAccount($account, function (int $treated, int $total) use ($account) {
                // Throttled by the service — this is what the profile page's
                // progress polling displays live ("12/45 operations").
                $account->update(['sync_result' => "{$treated}/{$total} operations"]);
            });
            $account->update([
                'sync_status' => 'done',
                'sync_result' => "imported {$result['imported']}, already known {$result['skipped']} (of {$result['total']})",
            ]);
        } catch (WoobException $e) {
            $message = $e->getMessage();
            // The stored account id no longer matches what the module
            // reports (module update, closed account, ...): point the user
            // at the remedy instead of leaving a bare woob error.
            if (preg_match('/Account not found/i', $message)) {
                $message .= ' — the bank module no longer returns this account; remove and re-add it on the profile page.';
            }
            $account->update([
                'sync_status' => 'failed',
                'sync_result' => mb_substr($message, 0, 255),
            ]);
        }
    }

    /**
     * Unexpected failure (queue worker crash, ...): surface it on the account.
     */
    public function failed(?\Throwable $e): void
    {
        BankAccount::query()
            ->where('id', $this->accountId)
            ->update([
                'sync_status' => 'failed',
                'sync_result' => mb_substr('Sync failed: '.$e->getMessage(), 0, 255),
            ]);
    }
}
