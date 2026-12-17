<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user-managed rule auto-categorizing synced transactions: when the
 * transaction description contains the pattern (case-insensitive), the
 * transaction is filed under the rule's budget.
 *
 * Patterns are stored lowercased and trimmed; the first rule created
 * (lowest id) wins when several patterns match.
 */
class CategoryRule extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'budget_id',
        'pattern',
    ];

    /**
     * Normalize patterns to a trimmed lowercase form so matching is
     * case-insensitive and the (user_id, pattern) unique index is exact.
     */
    protected function pattern(): Attribute
    {
        return Attribute::set(
            fn ($value) => mb_strtolower(trim((string) $value))
        );
    }

    /**
     * Get the budget transactions matching this rule are categorized into.
     */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /**
     * Get the user that owns the rule.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
