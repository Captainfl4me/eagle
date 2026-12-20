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
use Illuminate\Support\Str;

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

        $account->update([
            'sync_status' => 'running',
            'sync_result' => 'contacting your bank…',
            'sync_claimed_at' => now(),
        ]);

        $checkedCount = 0;
        $newCount = 0;
        $lastProgressWrite = null;

        try {
            $result = $service->syncAccount($account, function (int $checked, int $imported) use ($account, &$checkedCount, &$newCount, &$lastProgressWrite): void {
                $checkedCount = $checked;
                $newCount = $imported;

                // The profile polls every two seconds; at most one progress
                // write per second avoids a database UPDATE per fast operation.
                // Counts above still advance so error messages stay exact.
                $now = hrtime(true) / 1e9;
                if ($lastProgressWrite !== null && $now - $lastProgressWrite < $this->progressInterval()) {
                    return;
                }
                $lastProgressWrite = $now;

                $operationLabel = Str::plural('operation', $checked);
                $account->update(['sync_result' => "{$checked} {$operationLabel} checked · {$imported} new"]);
            });
            $account->update([
                'sync_status' => 'done',
                'sync_result' => "imported {$result['imported']}, already known {$result['skipped']} (of {$result['total']})",
                'sync_claimed_at' => null,
            ]);
        } catch (WoobException $e) {
            $message = $e->getMessage();
            if ($newCount > 0) {
                $message .= " — partial import: {$newCount} new ({$checkedCount} checked)";
            }
            // The stored account id no longer matches what the module
            // reports (module update, closed account, ...): point the user
            // at the remedy instead of leaving a bare woob error.
            if (preg_match('/Account not found/i', $message)) {
                $message .= ' — the bank module no longer returns this account; remove and re-add it on the profile page.';
            }
            $account->update([
                'sync_status' => 'failed',
                'sync_result' => mb_substr($message, 0, 255),
                'last_sync_failed' => true,
                'sync_claimed_at' => null,
            ]);
        }
    }

    /**
     * Minimum seconds between progress writes; the final result is always written.
     */
    protected function progressInterval(): float
    {
        return 1.0;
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
                'last_sync_failed' => true,
                'sync_claimed_at' => null,
            ]);
    }
}
