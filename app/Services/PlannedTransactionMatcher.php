<?php

namespace App\Services;

use App\Models\Transaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PlannedTransactionMatcher
{
    public function isOverduePending(Transaction $transaction): bool
    {
        return $transaction->status === Transaction::STATUS_PENDING
            && $transaction->planned_date !== null
            && $transaction->planned_date->isBefore(now()->startOfDay());
    }

    public function suggestionsFor(Transaction $planned, int $userId): Collection
    {
        if (! $this->isOverduePending($planned)) {
            return collect();
        }

        return $this->candidatesQuery($planned, $userId)
            ->with(['budget', 'bankAccount'])
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    public function matchTransaction(Transaction $planned, int $transactionId, int $userId): Transaction
    {
        // Exception messages are translation key suffixes (see lang/*/messages.php),
        // translated by PlannedTransactionController when shown to the user.
        if (! $this->isOverduePending($planned)) {
            throw new InvalidArgumentException('match_not_overdue');
        }

        $actual = $this->candidatesQuery($planned, $userId)
            ->lockForUpdate()
            ->find($transactionId);

        if (! $actual) {
            throw new InvalidArgumentException('match_not_available');
        }

        try {
            DB::transaction(function () use ($planned, $actual) {
                $planned->update([
                    'status' => Transaction::STATUS_COMPLETED,
                    'actual_date' => $actual->date,
                    'date' => $actual->date,
                    'matched_transaction_id' => $actual->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('match_already_matched');
        }

        return $planned->fresh()->load('matchedTransaction');
    }

    private function candidatesQuery(Transaction $planned, int $userId)
    {
        return Transaction::completed()
            ->whereNull('planned_date')
            ->where('budget_id', $planned->budget_id)
            ->where('amount', $planned->amount)
            ->where('is_credit', $planned->is_credit)
            ->whereDate('date', '>=', $planned->planned_date->format('Y-m-d'))
            ->whereDoesntHave('matchedPlans')
            ->whereHas('budget', fn ($query) => $query->where('user_id', $userId));
    }
}
