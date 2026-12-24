<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\BudgetMonth;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies the monthly transactions list: month-scoped listing, budget
 * categorization, ownership scoping, and immutability of the date.
 */
class TransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $groceries;

    private Budget $rent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->groceries = Budget::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Groceries',
            'start_month' => '2024-01-01',
            'start_amount' => 500,
        ]);
        $this->rent = Budget::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Rent',
            'start_month' => '2024-01-01',
            'start_amount' => 1500,
        ]);
    }

    public function test_index_shows_only_the_selected_month()
    {
        $this->actingAs($this->user);

        Transaction::create(['budget_id' => $this->groceries->id, 'date' => '2024-01-15', 'amount' => 42.50, 'description' => 'Weekly shop']);
        Transaction::create(['budget_id' => $this->rent->id, 'date' => '2024-02-01', 'amount' => 800]);

        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertStatus(200);
        $response->assertSee('Weekly shop');
        $response->assertSee('$42.50');
        $response->assertDontSee('$800.00');

        $response = $this->get(route('transactions.index', ['month' => '2024-02']));
        $response->assertSee('$800.00');
        $response->assertDontSee('Weekly shop');
    }

    public function test_index_shows_the_net_total_of_the_month()
    {
        $this->actingAs($this->user);

        $bankAccount = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create(['budget_id' => $this->rent->id, 'date' => '2024-01-02', 'amount' => 850]);
        Transaction::create([
            'budget_id' => null,
            'bank_account_id' => $bankAccount->id,
            'external_id' => 'salary',
            'is_credit' => true,
            'date' => '2024-01-01',
            'amount' => 2000,
        ]);

        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertStatus(200);
        $response->assertSee('Net total');
        $response->assertSee('+$1,150.00');
        // The old behaviour summed absolute values and was misleading with income.
        $response->assertDontSee('$2,850.00');
    }

    public function test_index_filter_shows_only_uncategorized_transactions()
    {
        $this->actingAs($this->user);

        $bankAccount = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create(['budget_id' => $this->rent->id, 'date' => '2024-01-02', 'amount' => 850, 'description' => 'Categorized rent payment']);
        Transaction::create([
            'budget_id' => null,
            'bank_account_id' => $bankAccount->id,
            'external_id' => 'op1',
            'date' => '2024-01-03',
            'amount' => 12.34,
            'description' => 'Bakery',
        ]);

        $response = $this->get(route('transactions.index', ['month' => '2024-01', 'filter' => 'uncategorized']));
        $response->assertStatus(200);
        $response->assertSee('Bakery');
        $response->assertDontSee('Categorized rent payment');
        $response->assertDontSee('No uncategorized transactions');

        // A month without uncategorized transactions shows the dedicated empty state.
        $response = $this->get(route('transactions.index', ['month' => '2024-02', 'filter' => 'uncategorized']));
        $response->assertSee('No uncategorized transactions');

        // Without the filter, everything is listed.
        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertSee('Categorized rent payment');
        $response->assertSee('Bakery');
    }

    public function test_index_hides_the_add_transaction_form_behind_a_modal()
    {
        $this->actingAs($this->user);

        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertStatus(200);

        // The form only renders inside the modal, which starts closed.
        $content = $response->getContent();
        $this->assertStringContainsString('data-modal-open="add-transaction-modal"', $content);
        $this->assertStringContainsString('id="add-transaction-modal"', $content);
        $this->assertStringContainsString('aria-labelledby="add-transaction-title"', $content);
        $this->assertDoesNotMatchRegularExpression('/<dialog[^>]*data-modal\s+open/', $content);
        $this->assertStringContainsString('js/modal.js', $content);
    }

    public function test_store_failure_reopens_the_add_transaction_modal()
    {
        $this->actingAs($this->user);

        // No session access between the requests: it would age the flash data
        // the index view needs (the assertions below cover the bag end to end).
        $this->post(route('transactions.store', ['month' => '2024-01']), [
            'budget_id' => $this->groceries->id,
            'date' => '2024-02-01',
            'amount' => 10,
        ]);

        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertStatus(200);

        // The modal renders open, with the validation errors inside it.
        $content = $response->getContent();
        $this->assertMatchesRegularExpression('/<dialog[^>]*data-modal\s+open/', $content);
        $this->assertStringContainsString('must be a date before', $content);
    }

    public function test_update_failure_leaves_the_add_transaction_modal_closed()
    {
        $this->actingAs($this->user);

        $transaction = Transaction::create(['budget_id' => $this->groceries->id, 'date' => '2024-01-15', 'amount' => 42.50]);

        $this->patch(route('transactions.update', $transaction->id), ['amount' => 0]);

        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertStatus(200);
        $this->assertDoesNotMatchRegularExpression('/<dialog[^>]*data-modal\s+open/', $response->getContent());
    }

    public function test_update_and_destroy_preserve_the_uncategorized_filter()
    {
        $this->actingAs($this->user);

        $bankAccount = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $transaction = Transaction::create([
            'budget_id' => null,
            'bank_account_id' => $bankAccount->id,
            'external_id' => 'op1',
            'date' => '2024-01-15',
            'amount' => 42.50,
        ]);

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => $this->groceries->id,
            'amount' => 42.50,
            'filter' => 'uncategorized',
        ])->assertRedirect(route('transactions.index', ['month' => '2024-01', 'filter' => 'uncategorized']));

        $this->delete(route('transactions.destroy', $transaction->id), ['filter' => 'uncategorized'])
            ->assertRedirect(route('transactions.index', ['month' => '2024-01', 'filter' => 'uncategorized']));
    }

    public function test_index_budget_filter_shows_only_that_budgets_transactions()
    {
        $this->actingAs($this->user);

        Transaction::create(['budget_id' => $this->groceries->id, 'date' => '2024-01-15', 'amount' => 42.50, 'description' => 'Weekly shop']);
        Transaction::create(['budget_id' => $this->rent->id, 'date' => '2024-01-02', 'amount' => 850, 'description' => 'Monthly rent']);

        $response = $this->get(route('transactions.index', ['month' => '2024-01', 'budget' => $this->groceries->id]));

        $response->assertStatus(200);
        $response->assertSee('Weekly shop');
        $response->assertDontSee('Monthly rent');

        // Without the filter, both are listed.
        $response = $this->get(route('transactions.index', ['month' => '2024-01']));
        $response->assertSee('Weekly shop');
        $response->assertSee('Monthly rent');
    }

    public function test_index_budget_filter_rejects_a_foreign_budget()
    {
        $other = User::factory()->create();
        $foreignBudget = Budget::factory()->create(['user_id' => $other->id, 'start_month' => '2024-01-01']);

        $this->actingAs($this->user)
            ->get(route('transactions.index', ['month' => '2024-01', 'budget' => $foreignBudget->id]))
            ->assertNotFound();
    }

    public function test_update_and_destroy_preserve_the_budget_filter()
    {
        $this->actingAs($this->user);

        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
        ]);

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => $this->groceries->id,
            'amount' => 42.50,
            'budget' => $this->groceries->id,
        ])->assertRedirect(route('transactions.index', ['month' => '2024-01', 'budget' => $this->groceries->id]));

        $this->delete(route('transactions.destroy', $transaction->id), ['budget' => $this->groceries->id])
            ->assertRedirect(route('transactions.index', ['month' => '2024-01', 'budget' => $this->groceries->id]));
    }

    public function test_store_creates_a_categorized_transaction()
    {
        $this->actingAs($this->user);

        $response = $this->post(route('transactions.store', ['month' => '2024-03']), [
            'budget_id' => $this->groceries->id,
            'date' => '2024-03-10',
            'amount' => 25.99,
            'description' => 'Market',
        ]);

        $response->assertRedirect(route('transactions.index', ['month' => '2024-03']));
        $this->assertDatabaseHas('transactions', [
            'budget_id' => $this->groceries->id,
            'date' => '2024-03-10',
            'amount' => 25.99,
            'description' => 'Market',
        ]);
    }

    public function test_store_rejects_a_date_outside_the_selected_month()
    {
        $this->actingAs($this->user);

        $response = $this->post(route('transactions.store', ['month' => '2024-01']), [
            'budget_id' => $this->groceries->id,
            'date' => '2024-02-01',
            'amount' => 10,
        ]);

        $response->assertSessionHasErrorsIn('storeTransaction', 'date');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_store_rejects_a_date_outside_the_month_bounds()
    {
        $this->actingAs($this->user);

        $response = $this->post(route('transactions.store', ['month' => '2024-02']), [
            'budget_id' => $this->groceries->id,
            'date' => '2024-02-30',
            'amount' => 10,
        ]);

        $response->assertSessionHasErrorsIn('storeTransaction', 'date');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_store_rejects_another_users_budget()
    {
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id, 'start_month' => '2024-01-01']);
        $this->actingAs($this->user);

        $response = $this->post(route('transactions.store', ['month' => '2024-01']), [
            'budget_id' => $otherBudget->id,
            'date' => '2024-01-05',
            'amount' => 10,
        ]);

        $response->assertSessionHasErrorsIn('storeTransaction', 'budget_id');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_transactions_drive_the_realized_amount()
    {
        $this->actingAs($this->user);

        BudgetMonth::create([
            'budget_id' => $this->groceries->id,
            'month' => '2024-01-01',
            'budgeted_amount' => 300,
        ]);

        $this->post(route('transactions.store', ['month' => '2024-01']), [
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-20',
            'amount' => 50,
        ]);

        // Realized is computed from the categorized transactions, not stored:
        // the 50 debit files 50, and a 20 credit (refund) reduces it to 30.
        $this->realize($this->groceries, '2024-01-21', 20, isCredit: true);

        $calculator = app(BudgetCalculator::class);
        $this->assertSame(30.0, $calculator->realizedAtMonth($this->groceries, Carbon::parse('2024-01-01')));
        // Envelope: start 500 + (budgeted 300 - realized 30) = 770.
        $this->assertSame(770.0, $calculator->tailTotal($this->groceries, Carbon::parse('2024-01-31')));
    }

    public function test_update_changes_amount_and_description_but_not_date()
    {
        $this->actingAs($this->user);

        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
            'description' => 'Old',
        ]);

        $response = $this->patch(route('transactions.update', $transaction->id), [
            'amount' => 55,
            'description' => 'New',
        ]);

        $response->assertRedirect(route('transactions.index', ['month' => '2024-01']));
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'date' => '2024-01-15',
            'amount' => 55,
            'description' => 'New',
        ]);
    }

    public function test_update_can_recategorize_into_another_own_budget()
    {
        $this->actingAs($this->user);

        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
        ]);

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => $this->rent->id,
            'amount' => 42.50,
        ])->assertRedirect(route('transactions.index', ['month' => '2024-01']));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'budget_id' => $this->rent->id,
            'date' => '2024-01-15',
        ]);
    }

    public function test_update_rejects_another_users_budget_as_category()
    {
        $otherBudget = Budget::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->actingAs($this->user);

        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
        ]);

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => $otherBudget->id,
            'amount' => 42.50,
        ])->assertSessionHasErrors('budget_id');

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'budget_id' => $this->groceries->id,
        ]);
    }

    public function test_index_shows_uncategorized_synced_transactions_of_own_bank_account()
    {
        $this->actingAs($this->user);

        $bankAccount = BankAccount::factory()->create(['user_id' => $this->user->id]);
        Transaction::create([
            'budget_id' => null,
            'bank_account_id' => $bankAccount->id,
            'external_id' => 'op1',
            'date' => '2024-01-15',
            'amount' => 42.50,
            'description' => 'Synced bank op',
        ]);

        $response = $this->get(route('transactions.index', ['month' => '2024-01']));

        $response->assertOk();
        $response->assertSee('Synced bank op');
        $response->assertSee('Uncategorized');
    }

    public function test_index_hides_other_users_uncategorized_transactions()
    {
        $other = User::factory()->create();
        $otherAccount = BankAccount::factory()->create(['user_id' => $other->id]);
        Transaction::create([
            'budget_id' => null,
            'bank_account_id' => $otherAccount->id,
            'external_id' => 'op9',
            'date' => '2024-01-15',
            'amount' => 99,
            'description' => 'Someone elses bank op',
        ]);
        $this->actingAs($this->user);

        $this->get(route('transactions.index', ['month' => '2024-01']))
            ->assertDontSee('Someone elses bank op');
    }

    public function test_update_can_categorize_an_uncategorized_transaction()
    {
        $this->actingAs($this->user);

        $bankAccount = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $transaction = Transaction::create([
            'budget_id' => null,
            'bank_account_id' => $bankAccount->id,
            'external_id' => 'op1',
            'date' => '2024-01-15',
            'amount' => 42.50,
        ]);

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => $this->groceries->id,
            'amount' => 42.50,
        ])->assertRedirect(route('transactions.index', ['month' => '2024-01']));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'budget_id' => $this->groceries->id,
        ]);
    }

    public function test_update_can_uncategorize_a_transaction()
    {
        $this->actingAs($this->user);

        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
        ]);

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => '',
            'amount' => 42.50,
        ])->assertRedirect(route('transactions.index', ['month' => '2024-01']));

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'budget_id' => null,
        ]);
    }

    public function test_cannot_update_or_delete_another_users_transaction()
    {
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id, 'start_month' => '2024-01-01']);
        $transaction = Transaction::create([
            'budget_id' => $otherBudget->id,
            'date' => '2024-01-15',
            'amount' => 100,
        ]);
        $this->actingAs($this->user);

        $this->patch(route('transactions.update', $transaction->id), ['amount' => 1])
            ->assertStatus(404);
        $this->delete(route('transactions.destroy', $transaction->id))
            ->assertStatus(404);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'amount' => 100]);
    }

    public function test_destroy_deletes_the_transaction()
    {
        $this->actingAs($this->user);

        $transaction = Transaction::create([
            'budget_id' => $this->rent->id,
            'date' => '2024-01-01',
            'amount' => 800,
        ]);

        $this->delete(route('transactions.destroy', $transaction->id))
            ->assertRedirect(route('transactions.index', ['month' => '2024-01']));
        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
    }

    public function test_index_requires_authentication()
    {
        $this->get(route('transactions.index'))->assertRedirect(route('login'));
    }

    public function test_month_navigation_shows_adjacent_month_labels()
    {
        $this->actingAs($this->user);

        $response = $this->get(route('transactions.index', ['month' => '2024-03']));

        $response->assertStatus(200);
        $response->assertSee('aria-label="Previous month, February 2024"', false);
        $response->assertSee('aria-label="Next month, April 2024"', false);
        $response->assertSee('>Feb 2024</span>', false);
        $response->assertSee('>Apr 2024</span>', false);
    }

    public function test_month_navigation_preserves_active_filters()
    {
        $this->actingAs($this->user);

        $response = $this->get(route('transactions.index', ['month' => '2024-03', 'budget' => $this->groceries->id]));

        $response->assertStatus(200);
        $response->assertSee('month=2024-02', false);
        $response->assertSee('month=2024-04', false);
        $response->assertSee('budget='.$this->groceries->id, false);
    }
}
