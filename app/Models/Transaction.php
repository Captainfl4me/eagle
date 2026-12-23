<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const TYPE_DEBIT = 'debit';

    public const TYPE_CREDIT = 'credit';

    public const TYPE_REFUND = 'refund';

    protected $fillable = [
        'budget_id',
        'date',
        'planned_date',
        'actual_date',
        'matched_transaction_id',
        'amount',
        'description',
        'bank_account_id',
        'external_id',
        'is_credit',
        'status',
        'transaction_type',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'planned_date' => 'date:Y-m-d',
        'actual_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'is_credit' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Transaction $transaction) {
            $transaction->status ??= self::STATUS_COMPLETED;
            $transaction->transaction_type ??= $transaction->is_credit ? self::TYPE_CREDIT : self::TYPE_DEBIT;

            if ($transaction->status === self::STATUS_COMPLETED && $transaction->actual_date === null) {
                $transaction->actual_date = $transaction->date;
            }
        });

        static::updating(function (Transaction $transaction) {
            if ($transaction->isDirty('is_credit') && ! $transaction->isDirty('transaction_type')) {
                $transaction->transaction_type = $transaction->is_credit ? self::TYPE_CREDIT : self::TYPE_DEBIT;
            }

            if ($transaction->status === self::STATUS_COMPLETED && $transaction->isDirty('date') && ! $transaction->isDirty('actual_date')) {
                $transaction->actual_date = $transaction->date;
            }
        });
    }

    public function signedAmount(): float
    {
        return $this->is_credit ? (float) $this->amount : -(float) $this->amount;
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED)
            ->whereNull('matched_transaction_id');
    }

    public function scopePlanned($query)
    {
        return $query->whereNotNull('planned_date');
    }

    /**
     * Get the budget (category) the transaction belongs to.
     */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /**
     * Get the bank account this transaction was synced from (null for manual ones).
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function matchedTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'matched_transaction_id');
    }

    public function matchedPlans(): HasMany
    {
        return $this->hasMany(Transaction::class, 'matched_transaction_id');
    }
}
