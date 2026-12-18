<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'budget_id',
        'date',
        'amount',
        'description',
        'bank_account_id',
        'external_id',
        'is_credit',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'is_credit' => 'boolean',
    ];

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
}
