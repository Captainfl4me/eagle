<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\CategoryRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CategoryRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies the auto-categorization matching: case-insensitive containment,
 * first-created rule wins, blank-safety, and the retro-apply scope.
 */
class CategoryRuleServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $food;

    private Budget $transport;

    private CategoryRuleService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->food = Budget::factory()->create(['user_id' => $this->user->id, 'name' => 'Food', 'start_month' => '2026-01-01']);
        $this->transport = Budget::factory()->create(['user_id' => $this->user->id, 'name' => 'Transport', 'start_month' => '2026-01-01']);
        $this->service = new CategoryRuleService;
    }

    public function test_match_is_case_insensitive_containment()
    {
        // "super u" (stored lowercased) matches "SUPER U PARIS 12".
        $rule = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'Super U']);

        $this->assertSame('super u', $rule->fresh()->pattern); // normalized on save
        $this->assertSame($rule->id, $this->service->match($this->service->rulesFor($this->user->id), 'SUPER U PARIS 12')->id);
        $this->assertNull($this->service->match($this->service->rulesFor($this->user->id), 'CARREFOUR CITY'));
    }

    public function test_match_ignores_null_and_empty_descriptions()
    {
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'a']);

        $this->assertNull($this->service->match($this->service->rulesFor($this->user->id), null));
        $this->assertNull($this->service->match($this->service->rulesFor($this->user->id), ''));
    }

    public function test_first_created_rule_wins()
    {
        $first = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'u']);
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->transport->id, 'pattern' => 'super u']);

        $matched = $this->service->match($this->service->rulesFor($this->user->id), 'SUPER U');
        $this->assertSame($first->id, $matched->id);
    }

    public function test_rules_are_scoped_to_their_owner()
    {
        $other = User::factory()->create();
        CategoryRule::create(['user_id' => $other->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $this->assertCount(0, $this->service->rulesFor($this->user->id));
    }

    public function test_apply_to_uncategorized_categorizes_own_synced_transactions_only()
    {
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id, 'start_month' => '2026-01-01']);
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $otherAccount = BankAccount::factory()->create(['user_id' => $other->id]);
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op1', 'date' => '2026-01-05', 'amount' => 12.34, 'description' => 'SUPER U PARIS']);
        Transaction::create(['bank_account_id' => $otherAccount->id, 'external_id' => 'op2', 'date' => '2026-01-05', 'amount' => 12.34, 'description' => 'SUPER U LYON']);
        // Manual transaction of this user: has a budget already, must not be touched.
        Transaction::create(['budget_id' => $this->transport->id, 'date' => '2026-01-06', 'amount' => 5]);
        // Own synced transaction with no description: skipped.
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op3', 'date' => '2026-01-07', 'amount' => 7.89]);

        $categorized = $this->service->applyToUncategorized($this->user);

        $this->assertSame(1, $categorized);
        $this->assertSame($this->food->id, Transaction::where('external_id', 'op1')->sole()->budget_id);
        $this->assertNull(Transaction::where('external_id', 'op2')->sole()->budget_id); // other user, untouched
        $this->assertSame($this->transport->id, Transaction::whereDate('date', '2026-01-06')->sole()->budget_id);
        $this->assertNull(Transaction::where('external_id', 'op3')->sole()->budget_id);
    }

    public function test_apply_to_uncategorized_without_rules_touches_nothing()
    {
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op1', 'date' => '2026-01-05', 'amount' => 12.34, 'description' => 'SUPER U PARIS']);

        $this->assertSame(0, $this->service->applyToUncategorized($this->user));
        $this->assertNull(Transaction::where('external_id', 'op1')->sole()->budget_id);
    }

    public function test_blank_pattern_stored_outside_the_controller_never_matches()
    {
        // The controller rejects blanks, but any other write path (tinker,
        // seeder, future code) could store one: it must stay inert, not
        // become a match-everything rule.
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => '   ']);

        $this->assertNull($this->service->match($this->service->rulesFor($this->user->id), 'COMPLETELY UNRELATED SHOP'));

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op1', 'date' => '2026-01-05', 'amount' => 12.34, 'description' => 'RANDOM SHOP']);
        $this->assertSame(0, $this->service->applyToUncategorized($this->user));
        $this->assertNull(Transaction::where('external_id', 'op1')->sole()->budget_id);
    }

    public function test_rule_pointing_at_another_users_budget_is_inert()
    {
        // Possible only outside the HTTP controller (which validates budget
        // ownership), but must never file transactions into another user's
        // budget — ownership of a transaction derives from its budget.
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id, 'start_month' => '2026-01-01']);
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $otherBudget->id, 'pattern' => 'super u']);

        $this->assertNull($this->service->match($this->service->rulesFor($this->user->id), 'SUPER U PARIS'));
        $this->assertSame(0, $this->service->applyToUncategorized($this->user));
    }
}
