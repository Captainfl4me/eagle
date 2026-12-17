<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Imports woob bank operations as transactions, idempotently.
 *
 * Dedup key is (bank_account_id, external_id) where external_id is the woob
 * operation id (fallback: a hash of date|amount|label when the backend gives
 * no id), so re-syncing never creates duplicates.
 */
class BankSyncService
{
    public function __construct(
        private WoobClient $woob,
        private CategoryRuleService $categoryRules = new CategoryRuleService,
    ) {}

    /**
     * Sync one bank account.
     *
     * @param  callable|null  $progress  optional fn(int $treated, int $total) — throttled
     *                                   live progress of the import loop (woob's own
     *                                   fetch happens before it and can't be counted)
     * @return array{imported: int, skipped: int, total: int}
     */
    public function syncAccount(BankAccount $account, ?callable $progress = null): array
    {
        $instance = 'eagle'.$account->id;
        $ops = $this->woob->history($account->account_id, $account->backend, $account->credentials, $instance);

        $imported = 0;
        $skipped = 0;
        $total = count($ops);
        $treated = 0;

        // Auto-categorization rules of the account's owner, loaded once:
        // newly imported transactions matching a rule are filed under its
        // budget instead of starting uncategorized.
        $rules = $this->categoryRules->rulesFor($account->user_id);

        foreach ($ops as $op) {
            $date = $op['date'] ?? $op['rdate'] ?? $op['vdate'] ?? null;
            $rawAmount = isset($op['amount']) ? (float) $op['amount'] : 0.0;

            // Skip operations we cannot place in time or without an amount.
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $date) || $rawAmount == 0.0) {
                $skipped++;
                $this->reportProgress($progress, ++$treated, $total);

                continue;
            }

            $date = substr($date, 0, 10);

            // "Import transactions since": ignore operations older than the
            // start date chosen when the account was added.
            if ($account->sync_since !== null && $date < $account->sync_since->format('Y-m-d')) {
                $skipped++;
                $this->reportProgress($progress, ++$treated, $total);

                continue;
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
                        // Imported transactions start uncategorized (budget_id null);
                        // the user categorizes them on /transactions.
                        'budget_id' => null,
                        'date' => $date,
                        'amount' => $amount,
                        'is_credit' => $rawAmount > 0,
                        'description' => $label !== null ? mb_substr((string) $label, 0, 255) : null,
                    ]
                );
            } catch (UniqueConstraintViolationException) {
                $skipped++;
                $this->reportProgress($progress, ++$treated, $total);

                continue;
            }

            if ($transaction->wasRecentlyCreated) {
                $imported++;

                $rule = $this->categoryRules->match($rules, $transaction->description);
                if ($rule !== null) {
                    $transaction->update(['budget_id' => $rule->budget_id]);
                }
            } else {
                $skipped++;
            }
            $this->reportProgress($progress, ++$treated, $total);
        }

        $account->update(['last_synced_at' => now()]);

        return ['imported' => $imported, 'skipped' => $skipped, 'total' => $total];
    }

    /**
     * Throttled progress reporting: the first operation, every 5th, and the last.
     */
    private function reportProgress(?callable $progress, int $treated, int $total): void
    {
        if ($progress === null || $total < 1) {
            return;
        }

        if ($treated === 1 || $treated % 5 === 0 || $treated === $total) {
            $progress($treated, $total);
        }
    }

    /**
     * Sync several accounts (used by the bank:sync command).
     *
     * @param  array{imported: int, skipped: int, total: int}  $result
     * @return array<int, array{account: BankAccount, result?: array, error?: string}>
     */
    public function syncMany(Collection $accounts): array
    {
        $out = [];
        foreach ($accounts as $account) {
            try {
                $out[] = ['account' => $account, 'result' => $this->syncAccount($account)];
            } catch (WoobException $e) {
                $out[] = ['account' => $account, 'error' => $e->getMessage()];
            }
        }

        return $out;
    }
}
