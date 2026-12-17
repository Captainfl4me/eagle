<?php

namespace App\Services;

use App\Models\CategoryRule;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Auto-categorization by name rules: the first rule whose pattern is
 * contained (case-insensitively) in a transaction's description files it
 * under the rule's budget.
 */
class CategoryRuleService
{
    /**
     * All rules of a user in match order (first created wins).
     *
     * Rules pointing at a budget owned by someone else — possible only
     * outside the HTTP controller, which validates ownership — are inert:
     * they never match, so a mis-linked rule cannot file a transaction
     * into another user's budget.
     *
     * @return Collection<int, CategoryRule>
     */
    public function rulesFor(int $userId): Collection
    {
        return CategoryRule::where('user_id', $userId)
            ->whereHas('budget', fn ($q) => $q->where('user_id', $userId))
            ->orderBy('id')
            ->get();
    }

    /**
     * The first rule matching the description, or null.
     */
    public function match(Collection $rules, ?string $description): ?CategoryRule
    {
        if ($description === null || $description === '') {
            return null;
        }

        foreach ($rules as $rule) {
            // Defense in depth: the controller rejects blank patterns, but a
            // blank stored through any other path would match EVERY
            // description (mb_strpos($x, '') returns 0, not false).
            if ($rule->pattern === '') {
                continue;
            }

            if (mb_strpos(mb_strtolower($description), $rule->pattern) !== false) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Apply the user's rules to their existing uncategorized synced
     * transactions. Already-categorized transactions are never touched.
     *
     * @return int the number of transactions newly categorized
     */
    public function applyToUncategorized(User $user): int
    {
        $rules = $this->rulesFor($user->id);

        if ($rules->isEmpty()) {
            return 0;
        }

        $categorized = 0;

        Transaction::whereNull('budget_id')
            ->whereNotNull('description')
            ->whereHas('bankAccount', fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('id')
            ->get()
            ->each(function (Transaction $transaction) use ($rules, &$categorized) {
                $rule = $this->match($rules, $transaction->description);

                if ($rule !== null) {
                    $transaction->update(['budget_id' => $rule->budget_id]);
                    $categorized++;
                }
            });

        return $categorized;
    }
}
