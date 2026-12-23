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

class PlannedTransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $budget;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-23 12:00:00');
        $this->user = User::factory()->create();
        $this->budget = Budget::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Home',
            'start_month' => '2026-01-01',
            'start_amount' => 1000,
        ]);
        BudgetMonth::create([
            'budget_id' => $this->budget->id,
            'month' => '2026-12-01',
            'budgeted_amount' => 500,
        ]);
        BudgetMonth::create([
            'budget_id' => $this->budget->id,
            'month' => '2027-01-01',
            'budgeted_amount' => 500,
        ]);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_planned_transaction_page_requires_authentication(): void
    {
        auth()->logout();

        $this->get(route('planned-transactions.index'))->assertRedirect(route('login'));
    }

    public function test_user_can_create_a_future_debit_without_affecting_realized_totals(): void
    {
        $response = $this->post(route('planned-transactions.store'), $this->validData([
            'transaction_type' => Transaction::TYPE_DEBIT,
            'planned_date' => '2027-01-15',
            'amount' => 125.50,
            'description' => 'January rent',
        ]));

        $response->assertRedirect(route('planned-transactions.index'));
        $transaction = Transaction::sole();
        $this->assertSame(Transaction::STATUS_PENDING, $transaction->status);
        $this->assertSame(Transaction::TYPE_DEBIT, $transaction->transaction_type);
        $this->assertSame('2027-01-15', $transaction->planned_date->format('Y-m-d'));
        $this->assertNull($transaction->actual_date);
        $this->assertFalse($transaction->is_credit);
        $this->assertSame(0.0, $this->realized('2026-12-01'));
        $this->assertSame(0.0, $this->realized('2027-01-01'));

        $this->get(route('transactions.index', ['month' => '2027-01']))
            ->assertOk()
            ->assertDontSee('January rent');
        $this->get(route('planned-transactions.index'))
            ->assertOk()
            ->assertSee('January rent')
            ->assertSee('Needs confirmation')
            ->assertSee('Pending');
    }

    public function test_user_can_plan_credits_and_refunds_with_the_correct_sign(): void
    {
        $this->post(route('planned-transactions.store'), $this->validData([
            'transaction_type' => Transaction::TYPE_CREDIT,
            'planned_date' => '2027-01-05',
            'amount' => 2000,
            'description' => 'Salary',
        ]));
        $this->post(route('planned-transactions.store'), $this->validData([
            'transaction_type' => Transaction::TYPE_REFUND,
            'planned_date' => '2027-01-06',
            'amount' => 25,
            'description' => 'Supplier refund',
        ]));

        $credit = Transaction::where('description', 'Salary')->sole();
        $refund = Transaction::where('description', 'Supplier refund')->sole();
        $this->assertTrue($credit->is_credit);
        $this->assertTrue($refund->is_credit);
        $this->assertSame(2000.0, $credit->signedAmount());
        $this->assertSame(25.0, $refund->signedAmount());
        $this->assertSame(0.0, $this->realized('2027-01-01'));

        $this->get(route('planned-transactions.index', ['type' => 'refund']))
            ->assertOk()
            ->assertSee('Supplier refund')
            ->assertDontSee('Salary');
    }

    public function test_confirming_a_planned_transaction_adds_it_to_actual_activity_once(): void
    {
        $this->post(route('planned-transactions.store'), $this->validData([
            'planned_date' => '2027-01-15',
            'amount' => 125.50,
            'description' => 'January rent',
        ]));
        $transaction = Transaction::sole();

        $this->post(route('planned-transactions.complete', $transaction->id), [
            'actual_date' => '2027-02-16',
        ])->assertRedirect(route('planned-transactions.index'));

        $transaction->refresh();
        $this->assertSame(Transaction::STATUS_COMPLETED, $transaction->status);
        $this->assertSame('2027-02-16', $transaction->actual_date->format('Y-m-d'));
        $this->assertSame('2027-02-16', $transaction->date->format('Y-m-d'));
        $this->assertSame(0.0, $this->realized('2027-01-01'));
        $this->assertSame(125.5, $this->realized('2027-02-01'));
        $this->assertSame(1, Transaction::count());

        $this->get(route('transactions.index', ['month' => '2027-01']))
            ->assertOk()
            ->assertDontSee('January rent');
        $this->get(route('transactions.index', ['month' => '2027-02']))
            ->assertOk()
            ->assertSee('January rent')
            ->assertSee('confirmed plan');
        $this->get(route('planned-transactions.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('January rent')
            ->assertSee('Confirmed movements');
    }

    public function test_reopening_a_confirmed_transaction_removes_it_from_realized_totals(): void
    {
        $transaction = $this->createPlannedTransaction();
        $this->post(route('planned-transactions.complete', $transaction->id), ['actual_date' => '2027-01-16']);
        $this->assertSame(125.5, $this->realized('2027-01-01'));

        $this->post(route('planned-transactions.reopen', $transaction->id))
            ->assertRedirect(route('planned-transactions.index'));

        $transaction->refresh();
        $this->assertSame(Transaction::STATUS_PENDING, $transaction->status);
        $this->assertNull($transaction->actual_date);
        $this->assertSame('2027-01-15', $transaction->date->format('Y-m-d'));
        $this->assertSame(0.0, $this->realized('2027-01-01'));
    }

    public function test_user_can_edit_planned_details_and_actual_date(): void
    {
        $transaction = $this->createPlannedTransaction();
        $this->post(route('planned-transactions.complete', $transaction->id), ['actual_date' => '2027-01-16']);

        $this->patch(route('planned-transactions.update', $transaction->id), $this->validData([
            'planned_date' => '2027-02-01',
            'actual_date' => '2027-02-02',
            'amount' => 200,
            'transaction_type' => Transaction::TYPE_REFUND,
            'description' => 'Updated refund',
        ]))->assertRedirect(route('planned-transactions.index'));

        $transaction->refresh();
        $this->assertSame('2027-02-01', $transaction->planned_date->format('Y-m-d'));
        $this->assertSame('2027-02-02', $transaction->actual_date->format('Y-m-d'));
        $this->assertSame('2027-02-02', $transaction->date->format('Y-m-d'));
        $this->assertSame(200.0, (float) $transaction->amount);
        $this->assertSame(Transaction::TYPE_REFUND, $transaction->transaction_type);
        $this->assertTrue($transaction->is_credit);
        $this->assertSame(-200.0, $this->realized('2027-02-01'));
    }

    public function test_user_can_delete_a_planned_transaction(): void
    {
        $transaction = $this->createPlannedTransaction();

        $this->delete(route('planned-transactions.destroy', $transaction->id))
            ->assertRedirect(route('planned-transactions.index'));
        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
    }

    public function test_filters_are_applied_and_preserved_after_actions(): void
    {
        $this->createPlannedTransaction(['description' => 'Mortgage', 'transaction_type' => Transaction::TYPE_DEBIT]);
        $this->createPlannedTransaction(['description' => 'Salary', 'transaction_type' => Transaction::TYPE_CREDIT]);

        $this->get(route('planned-transactions.index', ['status' => 'pending', 'type' => 'credit']))
            ->assertOk()
            ->assertSee('Salary')
            ->assertDontSee('Mortgage');

        $transaction = Transaction::where('description', 'Salary')->sole();
        $this->post(route('planned-transactions.complete', $transaction->id), [
            'actual_date' => '2027-01-16',
            'filter_status' => 'pending',
            'filter_type' => 'credit',
        ])->assertRedirect(route('planned-transactions.index', ['status' => 'pending', 'type' => 'credit']));
    }

    public function test_validation_errors_are_scoped_to_the_relevant_form(): void
    {
        $transaction = $this->createPlannedTransaction();

        $response = $this->from(route('planned-transactions.index'))->followingRedirects()->patch(route('planned-transactions.update', $transaction->id), $this->validData([
            'amount' => 0,
            'transaction_id' => $transaction->id,
        ]));

        $response->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('edit-'.$transaction->id.'-amount-error', $content);
        $this->assertStringContainsString('aria-describedby="edit-'.$transaction->id.'-amount-error"', $content);
        $this->assertStringContainsString('aria-invalid="true"', $content);
        $this->assertStringNotContainsString('create-amount-error', $content);
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $transaction = $this->createPlannedTransaction();
        $this->post(route('planned-transactions.complete', $transaction->id), ['actual_date' => '2027-01-16']);

        $this->post(route('planned-transactions.complete', $transaction->id), ['actual_date' => '2027-01-17'])
            ->assertStatus(422);
        $this->post(route('planned-transactions.reopen', $transaction->id));
        $this->post(route('planned-transactions.reopen', $transaction->id))
            ->assertStatus(422);
    }

    public function test_user_cannot_access_or_modify_another_users_planned_transaction(): void
    {
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id]);
        $transaction = Transaction::create([
            'budget_id' => $otherBudget->id,
            'date' => '2027-01-15',
            'planned_date' => '2027-01-15',
            'amount' => 50,
            'status' => Transaction::STATUS_PENDING,
            'transaction_type' => Transaction::TYPE_DEBIT,
        ]);

        $this->get(route('planned-transactions.index'))->assertDontSee('50.00');
        $this->patch(route('planned-transactions.update', $transaction->id), $this->validData())->assertNotFound();
        $this->post(route('planned-transactions.complete', $transaction->id), ['actual_date' => '2027-01-16'])->assertNotFound();
        $this->post(route('planned-transactions.match', $transaction->id), ['matched_transaction_id' => $transaction->id])->assertNotFound();
        $this->post(route('planned-transactions.reopen', $transaction->id))->assertNotFound();
        $this->delete(route('planned-transactions.destroy', $transaction->id))->assertNotFound();
    }

    public function test_user_cannot_use_another_users_budget(): void
    {
        $otherBudget = Budget::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->post(route('planned-transactions.store'), $this->validData(['budget_id' => $otherBudget->id]))
            ->assertSessionHasErrorsIn('storePlannedTransaction', 'budget_id');
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_budget_filter_rejects_a_foreign_budget(): void
    {
        $otherBudget = Budget::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->get(route('planned-transactions.index', ['budget' => $otherBudget->id]))->assertNotFound();
    }

    public function test_planned_page_has_accessible_labels_and_status_explanations(): void
    {
        $this->createPlannedTransaction();

        $response = $this->get(route('planned-transactions.index'));
        $response->assertOk()
            ->assertSee('Pending means planned, not spent.')
            ->assertSee('Movement type')
            ->assertSee('Planned date')
            ->assertSee('Confirm movement')
            ->assertSee('Pending movements stay out of realized totals.');

        $content = $response->getContent();
        $this->assertStringContainsString('for="create-description"', $content);
        $this->assertStringContainsString('id="create-description"', $content);
        $this->assertStringContainsString('for="create-amount"', $content);
        $this->assertStringContainsString('id="create-amount"', $content);
    }

    public function test_pending_plans_cannot_be_changed_through_ordinary_transaction_routes(): void
    {
        $transaction = $this->createPlannedTransaction();

        $this->patch(route('transactions.update', $transaction->id), [
            'budget_id' => $this->budget->id,
            'amount' => 200,
            'description' => 'Changed outside the plan',
        ])->assertNotFound();
        $this->delete(route('transactions.destroy', $transaction->id))->assertNotFound();

        $this->assertSame(125.5, (float) $transaction->fresh()->amount);
        $this->assertSame('Planned movement', $transaction->fresh()->description);
    }

    public function test_ordinary_transactions_keep_completed_defaults(): void
    {
        $this->post(route('transactions.store', ['month' => '2027-01']), [
            'budget_id' => $this->budget->id,
            'date' => '2027-01-10',
            'amount' => 75,
            'description' => 'Ordinary debit',
        ])->assertRedirect(route('transactions.index', ['month' => '2027-01']));

        $debit = Transaction::sole();
        $this->assertSame(Transaction::STATUS_COMPLETED, $debit->status);
        $this->assertSame(Transaction::TYPE_DEBIT, $debit->transaction_type);
        $this->assertSame('2027-01-10', $debit->actual_date->format('Y-m-d'));
        $this->assertNull($debit->planned_date);

        $credit = Transaction::create([
            'budget_id' => $this->budget->id,
            'date' => '2027-01-11',
            'amount' => 20,
            'is_credit' => true,
        ]);
        $this->assertSame(Transaction::STATUS_COMPLETED, $credit->status);
        $this->assertSame(Transaction::TYPE_CREDIT, $credit->transaction_type);
        $this->assertSame('2027-01-11', $credit->actual_date->format('Y-m-d'));

        $credit->update(['is_credit' => false]);
        $this->assertSame(Transaction::TYPE_DEBIT, $credit->transaction_type);
    }

    public function test_overdue_plan_suggests_only_matching_manual_and_synced_transactions(): void
    {
        $this->createPlannedTransaction([
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
            'description' => 'Overdue planned movement',
        ]);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $otherBudget = Budget::factory()->create(['user_id' => $this->user->id]);

        $this->createActualTransaction(['description' => 'Manual match', 'date' => '2026-12-20']);
        $this->createActualTransaction([
            'description' => 'Synced match',
            'date' => '2026-12-21',
            'bank_account_id' => $account->id,
            'external_id' => 'synced-match',
        ]);
        $this->createActualTransaction(['description' => 'Before planned date', 'date' => '2026-12-19']);
        $this->createActualTransaction(['description' => 'Different amount', 'amount' => 200]);
        $this->createActualTransaction(['description' => 'Different category', 'budget_id' => $otherBudget->id]);
        $this->createActualTransaction(['description' => 'Different direction', 'is_credit' => true]);

        $this->get(route('planned-transactions.index'))
            ->assertOk()
            ->assertSee('Suggested matches')
            ->assertSee('Manual match')
            ->assertSee('Synced match')
            ->assertSee('Manual')
            ->assertSee('Synced')
            ->assertDontSee('Before planned date')
            ->assertDontSee('Different amount')
            ->assertDontSee('Different category')
            ->assertDontSee('Different direction');
    }

    public function test_future_plan_does_not_show_match_suggestions(): void
    {
        $this->createPlannedTransaction();
        $this->createActualTransaction(['date' => '2027-01-15', 'description' => 'Future actual match']);

        $this->get(route('planned-transactions.index'))
            ->assertOk()
            ->assertDontSee('Suggested matches')
            ->assertDontSee('Future actual match');
    }

    public function test_user_can_match_an_overdue_plan_without_double_counting_the_actual_transaction(): void
    {
        $planned = $this->createPlannedTransaction([
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
        ]);
        $actual = $this->createActualTransaction([
            'date' => '2026-12-22',
            'description' => 'Actual matched movement',
        ]);

        $this->assertSame(125.5, $this->realized('2026-12-01'));

        $this->post(route('planned-transactions.match', $planned->id), [
            'transaction_id' => $planned->id,
            'matched_transaction_id' => $actual->id,
        ])->assertRedirect(route('planned-transactions.index'));

        $planned->refresh();
        $this->assertSame(Transaction::STATUS_COMPLETED, $planned->status);
        $this->assertSame($actual->id, $planned->matched_transaction_id);
        $this->assertSame('2026-12-22', $planned->actual_date->format('Y-m-d'));
        $this->assertSame('2026-12-22', $planned->date->format('Y-m-d'));
        $this->assertNull($actual->fresh()->planned_date);
        $this->assertSame(125.5, $this->realized('2026-12-01'));
        $this->assertSame(2, Transaction::count());

        $response = $this->get(route('transactions.index', ['month' => '2026-12']));
        $response->assertOk()->assertSee('linked plan');
        $this->assertCount(1, $response->viewData('transactions'));
        $this->assertSame($actual->id, $response->viewData('transactions')->first()->id);

        $this->get(route('planned-transactions.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('Matched actual transaction')
            ->assertSee('Actual matched movement');
    }

    public function test_an_actual_transaction_can_only_be_matched_to_one_plan(): void
    {
        $first = $this->createPlannedTransaction([
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
            'description' => 'First plan',
        ]);
        $second = $this->createPlannedTransaction([
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
            'description' => 'Second plan',
        ]);
        $actual = $this->createActualTransaction();

        $this->post(route('planned-transactions.match', $first->id), [
            'transaction_id' => $first->id,
            'matched_transaction_id' => $actual->id,
        ])->assertRedirect(route('planned-transactions.index'));

        $this->post(route('planned-transactions.match', $second->id), [
            'transaction_id' => $second->id,
            'matched_transaction_id' => $actual->id,
        ])->assertSessionHasErrorsIn('matchPlannedTransaction', 'matched_transaction_id');

        $this->assertSame(Transaction::STATUS_PENDING, $second->fresh()->status);
        $this->assertSame(125.5, $this->realized('2026-12-01'));
    }

    public function test_reopening_a_matched_plan_keeps_the_actual_transaction_available(): void
    {
        $planned = $this->createPlannedTransaction([
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
        ]);
        $actual = $this->createActualTransaction(['description' => 'Reusable actual match']);
        $this->post(route('planned-transactions.match', $planned->id), [
            'transaction_id' => $planned->id,
            'matched_transaction_id' => $actual->id,
        ]);

        $this->post(route('planned-transactions.reopen', $planned->id))
            ->assertRedirect(route('planned-transactions.index'));

        $planned->refresh();
        $this->assertSame(Transaction::STATUS_PENDING, $planned->status);
        $this->assertNull($planned->matched_transaction_id);
        $this->assertSame(Transaction::STATUS_COMPLETED, $actual->fresh()->status);
        $this->assertSame(125.5, $this->realized('2026-12-01'));

        $this->get(route('planned-transactions.index'))
            ->assertOk()
            ->assertSee('Suggested matches')
            ->assertSee('Reusable actual match');
    }

    public function test_future_plan_cannot_be_closed_through_the_match_route(): void
    {
        $planned = $this->createPlannedTransaction();
        $actual = $this->createActualTransaction(['date' => '2027-01-15']);

        $this->post(route('planned-transactions.match', $planned->id), [
            'transaction_id' => $planned->id,
            'matched_transaction_id' => $actual->id,
        ])->assertSessionHasErrorsIn('matchPlannedTransaction', 'matched_transaction_id');

        $this->assertSame(Transaction::STATUS_PENDING, $planned->fresh()->status);
        $this->assertNull($planned->fresh()->matched_transaction_id);
    }

    public function test_deleting_a_matched_actual_transaction_also_deletes_its_linked_plan(): void
    {
        $planned = $this->createPlannedTransaction([
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
        ]);
        $actual = $this->createActualTransaction();
        $this->post(route('planned-transactions.match', $planned->id), [
            'transaction_id' => $planned->id,
            'matched_transaction_id' => $actual->id,
        ]);

        $this->delete(route('transactions.destroy', $actual->id))
            ->assertRedirect(route('transactions.index', ['month' => '2026-12']));

        $this->assertDatabaseMissing('transactions', ['id' => $actual->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $planned->id]);
        $this->assertSame(0.0, $this->realized('2026-12-01'));
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'budget_id' => $this->budget->id,
            'planned_date' => '2027-01-15',
            'amount' => 125.50,
            'transaction_type' => Transaction::TYPE_DEBIT,
            'description' => 'Planned movement',
        ], $overrides);
    }

    private function createPlannedTransaction(array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'budget_id' => $this->budget->id,
            'date' => '2027-01-15',
            'planned_date' => '2027-01-15',
            'actual_date' => null,
            'amount' => 125.50,
            'description' => 'Planned movement',
            'transaction_type' => Transaction::TYPE_DEBIT,
            'is_credit' => false,
            'status' => Transaction::STATUS_PENDING,
        ], $overrides));
    }

    private function createActualTransaction(array $overrides = []): Transaction
    {
        return Transaction::create(array_merge([
            'budget_id' => $this->budget->id,
            'date' => '2026-12-22',
            'amount' => 125.50,
            'description' => 'Actual movement',
            'is_credit' => false,
        ], $overrides));
    }

    private function realized(string $month): float
    {
        return app(BudgetCalculator::class)->realizedAtMonth($this->budget, Carbon::parse($month));
    }
}
