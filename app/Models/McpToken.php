<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Hidden(['token_hash'])]
class McpToken extends Model
{
    public const SCOPE_READ = 'read';

    public const SCOPE_FULL = 'full';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'scope',
        'last_used_at',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    /**
     * Get the user that owns the token.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Create a new MCP token for a user.
     *
     * Returns the model together with the plain-text token, which is only
     * available at creation time and must be shown to the user once.
     *
     * @return array{0: McpToken, 1: string}
     */
    public static function generate(User $user, string $name, string $scope): array
    {
        $plain = 'eagle_'.Str::random(48);

        $token = static::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'scope' => $scope,
        ]);

        return [$token, $plain];
    }

    /**
     * Find the token matching a plain-text bearer token, if any.
     */
    public static function findByPlainToken(string $plain): ?self
    {
        $hash = hash('sha256', $plain);
        $token = static::where('token_hash', $hash)->first();

        if (! $token || ! hash_equals($token->token_hash, $hash)) {
            return null;
        }

        return $token;
    }
}
