<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Streams woob bank operations as transactions, idempotently.
 *
 * Dedup key is (bank_account_id, external_id) where external_id is the woob
 * operation id (fallback: a hash of date|amount|label when the backend gives
 * no id), so re-syncing never creates duplicates. Operations are consumed in
 * woob's newest-first order; a configurable streak of known/old operations
 * stops the stream early while the hard operation cap remains as a safety net.
 */
class BankSyncService
{
    public function __construct(
        private WoobClient $woob,
        private CategoryRuleService $categoryRules = new CategoryRuleService,
        private ?int $maxOperations = null,
        private ?int $knownStreak = null,
    ) {
        $this->maxOperations ??= (int) config('services.woob.max_operations', 200);
        $this->knownStreak ??= (int) config('services.woob.known_streak', 10);
    }

    /**
     * Sync one bank account, importing operations as woob streams them.
     *
     * @param  callable|null  $progress  optional fn(int $checked, int $imported), called after every operation
     * @return array{imported: int, skipped: int, total: int}
     */
    public function syncAccount(BankAccount $account, ?callable $progress = null): array
    {
        // A failed attempt may have imported only the newest prefix. Its retry
        // must reach the missing older tail before early stopping is re-enabled.
        $retryingFailedSync = (bool) $account->last_sync_failed;
        $earlyStopEnabled = ! $retryingFailedSync && $this->knownStreak > 0;

        // Optimistic attempt marker: even SIGKILL/OOM/host reboot leaves
        // evidence that this attempt may have imported only a newest prefix.
        // Web/CLI claims and the queue retry delay prevent overlapping attempts;
        // confirmed completion below is the only path that clears the marker.
        $account->update(['last_sync_failed' => true]);

        $instance = 'eagle'.$account->id;
        $imported = 0;
        $skipped = 0;
        $treated = 0;
        $knownStreak = 0;
        $capReached = false;

        // Auto-categorization rules of the account's owner, loaded once:
        // newly imported transactions matching a rule are filed under its
        // budget instead of starting uncategorized.
        $rules = $this->categoryRules->rulesFor($account->user_id);

        try {
            $stream = $this->woob->streamHistory(
                $account->account_id,
                $account->backend,
                $account->credentials,
                $instance,
                function (array $op) use ($account, $rules, &$imported, &$skipped, &$treated, &$knownStreak, &$capReached, $progress, $earlyStopEnabled): bool {
                    // Ask woob for one extra operation so reaching the cap is
                    // distinguishable from a history that ends exactly at it.
                    // The extra operation is deliberately not imported.
                    if ($this->maxOperations > 0 && $treated >= $this->maxOperations) {
                        $capReached = true;

                        return false;
                    }

                    $outcome = $this->importOperation($account, $op, $rules);
                    $treated++;

                    if ($outcome === 'imported') {
                        $imported++;
                        $knownStreak = 0;
                    } elseif ($outcome === 'known' || $outcome === 'before_sync_since') {
                        $skipped++;
                        $knownStreak++;
                    } else {
                        // Invalid operations are skipped but do not prove that older
                        // operations are known, so they reset the early-stop streak.
                        $skipped++;
                        $knownStreak = 0;
                    }

                    $this->reportProgress($progress, $treated, $imported);

                    if ($earlyStopEnabled && $knownStreak >= $this->knownStreak) {
                        return false;
                    }

                    return true;
                },
                $this->maxOperations > 0 ? $this->maxOperations + 1 : 0
            );

            if ($capReached) {
                throw new WoobException("woob returned more than the {$this->maxOperations}-operation sync cap; sync is incomplete. Raise WOOB_MAX_OPERATIONS and retry (early stopping will be disabled).");
            }

            // json_line legitimately emits zero bytes for an empty account. A
            // prior failure alone does not make that response suspicious; only
            // existing transactions can evidence a partial import to protect.
            if ($stream['seen'] === 0 && $account->transactions()->exists()) {
                throw new WoobException('woob returned no operations for an account with existing transactions; sync is not confirmed.');
            }
        } catch (\Throwable $e) {
            $account->update(['last_sync_failed' => true, 'sync_claimed_at' => null]);
            throw $e;
        }

        $account->update(['last_synced_at' => now(), 'last_sync_failed' => false, 'sync_claimed_at' => null]);

        return ['imported' => $imported, 'skipped' => $skipped, 'total' => $treated];
    }

    /**
     * Import one streamed operation and classify the result for streak handling.
     *
     * @param  array<string, mixed>  $op
     * @param  Collection<int, mixed>  $rules
     * @return 'imported'|'known'|'before_sync_since'|'skipped'
     */
    private function importOperation(BankAccount $account, array $op, Collection $rules): string
    {
        $date = $op['date'] ?? $op['rdate'] ?? $op['vdate'] ?? null;
        $rawAmount = isset($op['amount']) ? (float) $op['amount'] : 0.0;

        // Skip operations we cannot place in time or without an amount.
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $date) || $rawAmount == 0.0) {
            return 'skipped';
        }

        $date = substr($date, 0, 10);

        // "Import transactions since": ignore operations older than the
        // start date chosen when the account was added. These old operations
        // count toward the early-stop streak because history is newest-first.
        if ($account->sync_since !== null && $date < $account->sync_since->format('Y-m-d')) {
            return 'before_sync_since';
        }

        $amount = round(abs($rawAmount), 2);
        $label = $op['label'] ?? $op['raw'] ?? null;
        $externalId = isset($op['id']) && (string) $op['id'] !== ''
            ? (string) $op['id']
            : hash('sha256', $date.'|'.$amount.'|'.$label);

        // firstOrCreate has a small race window when two syncs of the same
        // account overlap (queue worker + cron): the unique index is the
        // authoritative guard, so treat a violation as "already known".
        try {
            $transaction = Transaction::firstOrCreate(
                ['bank_account_id' => $account->id, 'external_id' => $externalId],
                [
                    // Uncategorized unless a name rule matches below;
                    // the user can also categorize on /transactions.
                    'budget_id' => null,
                    'date' => $date,
                    'amount' => $amount,
                    'is_credit' => $rawAmount > 0,
                    'description' => $label !== null ? mb_substr((string) $label, 0, 255) : null,
                ]
            );
        } catch (UniqueConstraintViolationException) {
            return 'known';
        }

        if (! $transaction->wasRecentlyCreated) {
            return 'known';
        }

        $rule = $this->categoryRules->match($rules, $transaction->description);
        if ($rule !== null) {
            $transaction->update(['budget_id' => $rule->budget_id]);
        }

        return 'imported';
    }

    /**
     * Report the live checked/new counters after every streamed operation.
     */
    private function reportProgress(?callable $progress, int $treated, int $imported): void
    {
        if ($progress !== null) {
            $progress($treated, $imported);
        }
    }

    /**
     * Sync several accounts (used by the bank:sync command), with the same
     * atomic per-account claim as the web controller.
     *
     * @return array<int, array{account: BankAccount, result?: array{imported: int, skipped: int, total: int}, error?: string}>
     */
    public function syncMany(Collection $accounts): array
    {
        $out = [];
        foreach ($accounts as $account) {
            if (! BankAccount::claimSync($account->id)) {
                $out[] = ['account' => $account, 'error' => 'A sync is already in progress.'];

                continue;
            }

            $account->update([
                'sync_status' => 'running',
                'sync_result' => 'contacting your bank…',
                'sync_claimed_at' => now(),
            ]);

            try {
                $result = $this->syncAccount($account);
                $account->update([
                    'sync_status' => 'done',
                    'sync_result' => "imported {$result['imported']}, already known {$result['skipped']} (of {$result['total']})",
                    'sync_claimed_at' => null,
                ]);
                $out[] = ['account' => $account, 'result' => $result];
            } catch (\Throwable $e) {
                $account->update([
                    'sync_status' => 'failed',
                    'sync_result' => mb_substr($e->getMessage(), 0, 255),
                    'last_sync_failed' => true,
                    'sync_claimed_at' => null,
                ]);

                if (! $e instanceof WoobException) {
                    throw $e;
                }

                $out[] = ['account' => $account, 'error' => $e->getMessage()];
            }
        }

        return $out;
    }
}
