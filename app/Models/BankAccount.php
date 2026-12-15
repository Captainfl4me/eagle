<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'name',
        'backend',
        'account_id',
        'default_budget_id',
        'credentials',
        'last_synced_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        // Encrypted at rest (AES-256-CBC via APP_KEY); read/write as an array.
        'credentials' => 'encrypted:array',
        'last_synced_at' => 'datetime',
    ];

    /**
     * Get the user that owns the bank account.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the budget imported transactions are categorized into by default.
     */
    public function defaultBudget(): BelongsTo
    {
        return $this->belongsTo(Budget::class, 'default_budget_id');
    }

    /**
     * Get the transactions synced from this bank account.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
