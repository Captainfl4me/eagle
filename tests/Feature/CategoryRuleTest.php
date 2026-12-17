<?php

namespace Tests\Feature;

use App\Jobs\SyncBankAccount;
use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\CategoryRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BankSyncService;
use App\Services\WoobClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWoobClient;
use Tests\TestCase;

/**
 * Verifies the categorization-rule pages: CRUD with owner scoping, the
 * retro-apply action, and auto-categorization of newly synced operations.
 */
class CategoryRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $food;

    private Budget $transport;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->food = Budget::factory()->create(['user_id' => $this->user->id, 'name' => 'Food', 'start_month' => '2026-01-01']);
        $this->transport = Budget::factory()->create(['user_id' => $this->user->id, 'name' => 'Transport', 'start_month' => '2026-01-01']);
    }

    public function test_index_lists_only_own_rules()
    {
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id, 'start_month' => '2026-01-01']);
        CategoryRule::create(['user_id' => $other->id, 'budget_id' => $otherBudget->id, 'pattern' => 'carrefour']);

        $response = $this->actingAs($this->user)->get(route('category-rules.index'));

        $response->assertStatus(200);
        $response->assertSee('super u');
        $response->assertSee('Food');
        $response->assertDontSee('carrefour');
    }

    public function test_store_creates_a_rule_for_an_own_budget()
    {
        $response = $this->actingAs($this->user)->post(route('category-rules.store'), [
            'pattern' => 'Super U',
            'budget_id' => $this->food->id,
        ]);

        $response->assertRedirect(route('category-rules.index'));
        $this->assertDatabaseHas('category_rules', [
            'user_id' => $this->user->id,
            'budget_id' => $this->food->id,
            'pattern' => 'super u', // normalized on save
        ]);
    }

    public function test_store_rejects_a_blank_pattern()
    {
        $response = $this->actingAs($this->user)->post(route('category-rules.store'), [
            'pattern' => '   ',
            'budget_id' => $this->food->id,
        ]);

        $response->assertSessionHasErrors('pattern');
        $this->assertDatabaseCount('category_rules', 0);
    }

    public function test_store_rejects_a_duplicate_pattern()
    {
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $response = $this->actingAs($this->user)->post(route('category-rules.store'), [
            'pattern' => 'SUPER U',
            'budget_id' => $this->transport->id,
        ]);

        $response->assertSessionHasErrors('pattern');
        $this->assertDatabaseCount('category_rules', 1);
    }

    public function test_store_rejects_another_users_budget()
    {
        $otherBudget = Budget::factory()->create(['user_id' => User::factory()->create()->id, 'start_month' => '2026-01-01']);

        $response = $this->actingAs($this->user)->post(route('category-rules.store'), [
            'pattern' => 'super u',
            'budget_id' => $otherBudget->id,
        ]);

        $response->assertSessionHasErrors('budget_id');
        $this->assertDatabaseCount('category_rules', 0);
    }

    public function test_update_changes_pattern_and_budget()
    {
        $rule = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $response = $this->actingAs($this->user)->patch(route('category-rules.update', $rule->id), [
            'pattern' => 'intermarché',
            'budget_id' => $this->transport->id,
        ]);

        $response->assertRedirect(route('category-rules.index'));
        $this->assertDatabaseHas('category_rules', [
            'id' => $rule->id,
            'budget_id' => $this->transport->id,
            'pattern' => 'intermarché',
        ]);
    }

    public function test_update_keeps_its_own_pattern_unique()
    {
        // Renaming a rule to (a case variant of) its own pattern must not trip
        // the per-user unique index.
        $rule = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $response = $this->actingAs($this->user)->patch(route('category-rules.update', $rule->id), [
            'pattern' => 'Super U ',
            'budget_id' => $this->food->id,
        ]);

        $response->assertRedirect(route('category-rules.index'));
        $this->assertSame('super u', $rule->fresh()->pattern);
    }

    public function test_update_and_destroy_are_owner_scoped()
    {
        $intruder = User::factory()->create();
        $rule = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $this->actingAs($intruder)->patch(route('category-rules.update', $rule->id), [
            'pattern' => 'hijacked',
            'budget_id' => $this->food->id,
        ])->assertNotFound();

        $this->actingAs($intruder)->delete(route('category-rules.destroy', $rule->id))->assertNotFound();

        $this->assertSame('super u', $rule->fresh()->pattern);
    }

    public function test_destroy_deletes_the_rule_but_keeps_transactions()
    {
        $rule = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op1', 'budget_id' => $this->food->id, 'date' => '2026-01-05', 'amount' => 10]);

        $response = $this->actingAs($this->user)->delete(route('category-rules.destroy', $rule->id));

        $response->assertRedirect(route('category-rules.index'));
        $this->assertDatabaseMissing('category_rules', ['id' => $rule->id]);
        $this->assertSame($this->food->id, Transaction::where('external_id', 'op1')->sole()->budget_id);
    }

    public function test_apply_categorizes_existing_uncategorized_transactions()
    {
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op1', 'date' => '2026-01-05', 'amount' => 12.34, 'description' => 'SUPER U PARIS']);
        Transaction::create(['bank_account_id' => $account->id, 'external_id' => 'op2', 'date' => '2026-01-06', 'amount' => 56.78, 'description' => 'BOULANGERIE']);

        $response = $this->actingAs($this->user)->post(route('category-rules.apply'));

        $response->assertRedirect(route('category-rules.index'))
            ->assertSessionHas('status', '1 transaction newly categorized.');
        $this->assertSame($this->food->id, Transaction::where('external_id', 'op1')->sole()->budget_id);
        $this->assertNull(Transaction::where('external_id', 'op2')->sole()->budget_id);
    }

    public function test_sync_auto_categorizes_newly_imported_operations()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -42.50, 'label' => 'SUPER U PARIS 12'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -30, 'label' => 'SNCF PARIS LYON'],
            ['id' => 'op3', 'date' => '2026-01-07', 'amount' => -9.99, 'label' => 'AMAZON MARKETPLACE'],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        // First created rule wins: "sncf" predates the broader "u" rule.
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->transport->id, 'pattern' => 'sncf']);
        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $this->assertSame($this->food->id, Transaction::where('external_id', 'op1')->sole()->budget_id);
        $this->assertSame($this->transport->id, Transaction::where('external_id', 'op2')->sole()->budget_id);
        $this->assertNull(Transaction::where('external_id', 'op3')->sole()->budget_id); // no rule matched
    }

    public function test_rules_require_authentication()
    {
        $this->get(route('category-rules.index'))->assertRedirect(route('login'));
    }

    public function test_store_rejects_array_pattern_input_with_422()
    {
        // Normalizing the input must not cast arrays to string: the 'string'
        // validation rule rejects them cleanly instead of a 500.
        $response = $this->actingAs($this->user)->post(route('category-rules.store'), [
            'pattern' => ['super u'],
            'budget_id' => $this->food->id,
        ]);

        $response->assertSessionHasErrors('pattern');
        $this->assertDatabaseCount('category_rules', 0);
    }

    public function test_update_rejects_a_blank_pattern()
    {
        $rule = CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $response = $this->actingAs($this->user)->patch(route('category-rules.update', $rule->id), [
            'pattern' => '  ',
            'budget_id' => $this->food->id,
        ]);

        $response->assertSessionHasErrors('pattern');
        $this->assertSame('super u', $rule->fresh()->pattern);
    }

    public function test_resync_leaves_known_rows_untouched_when_rules_match()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -42.50, 'label' => 'SUPER U PARIS 12'],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        CategoryRule::create(['user_id' => $this->user->id, 'budget_id' => $this->food->id, 'pattern' => 'super u']);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        // Re-categorize manually, then re-sync: the known row must not be
        // re-filed by the rule nor duplicated.
        Transaction::where('external_id', 'op1')->sole()->update(['budget_id' => $this->transport->id]);

        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $this->assertSame(1, Transaction::count());
        $this->assertSame($this->transport->id, Transaction::where('external_id', 'op1')->sole()->budget_id);
        $this->assertSame('imported 0, already known 1 (of 1)', $account->fresh()->sync_result);
    }
}
