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
        'credentials',
        'last_synced_at',
        'last_sync_failed',
        'sync_claimed_at',
        'sync_status',
        'sync_result',
        'sync_since',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        // Encrypted at rest (AES-256-CBC via APP_KEY); read/write as an array.
        'credentials' => 'encrypted:array',
        'last_synced_at' => 'datetime',
        'last_sync_failed' => 'boolean',
        'sync_claimed_at' => 'datetime',
        'sync_since' => 'date:Y-m-d',
    ];

    /**
     * Atomically claim this account for one web or CLI sync attempt.
     *
     * Active claims are exclusive. A claim left behind by an interrupted
     * process becomes reclaimable after the configured lease; the persisted
     * failure marker then forces a full retry without early stopping.
     */
    public static function claimSync(int $id): bool
    {
        $staleBefore = now()->subSeconds((int) config('services.woob.claim_ttl', 420));

        return static::query()
            ->where('id', $id)
            ->where(function ($query) use ($staleBefore) {
                $query->whereNotIn('sync_status', ['queued', 'running'])
                    ->orWhereNull('sync_status')
                    ->orWhere(function ($query) use ($staleBefore) {
                        $query->whereIn('sync_status', ['queued', 'running'])
                            ->where(function ($query) use ($staleBefore) {
                                $query->where('sync_claimed_at', '<', $staleBefore)
                                    ->orWhere(function ($query) use ($staleBefore) {
                                        // Legacy claims had no lease timestamp;
                                        // fall back to their last status update.
                                        $query->whereNull('sync_claimed_at')
                                            ->where('updated_at', '<', $staleBefore);
                                    });
                            });
                    });
            })
            ->update([
                'sync_status' => 'queued',
                'sync_result' => null,
                'sync_claimed_at' => now(),
            ]) === 1;
    }

    /**
     * Whether an active-looking claim belongs to an interrupted attempt.
     */
    public function syncClaimIsStale(): bool
    {
        if (! in_array($this->sync_status, ['queued', 'running'], true)) {
            return false;
        }

        $claimedAt = $this->sync_claimed_at ?? $this->updated_at;

        return $claimedAt !== null && $claimedAt->lessThan(
            now()->subSeconds((int) config('services.woob.claim_ttl', 420))
        );
    }

    /**
     * Get the user that owns the bank account.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the transactions synced from this bank account.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
