<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use App\Services\WoobClient;
use App\Services\WoobException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWoobClient;
use Tests\TestCase;

class BankSyncCommandTest extends TestCase
{
    use RefreshDatabase;

    private function accountFor(User $user, array $attributes = []): BankAccount
    {
        $budget = Budget::factory()->create(['user_id' => $user->id]);

        return BankAccount::factory()->create(array_merge([
            'user_id' => $user->id,
            'default_budget_id' => $budget->id,
        ], $attributes));
    }

    public function test_bank_sync_imports_transactions_for_all_accounts()
    {
        $user = User::factory()->create();
        $this->accountFor($user, ['name' => 'Checking']);
        $this->accountFor($user, ['name' => 'Savings', 'account_id' => '999']);

        $this->app->instance(WoobClient::class, new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A'],
        ]));

        $this->artisan('bank:sync')->assertExitCode(0);

        $this->assertSame(2, Transaction::count()); // one op imported per account
    }

    public function test_bank_sync_filters_by_account_and_user()
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $accountA = $this->accountFor($userA);
        $accountB = $this->accountFor($userB);

        $this->app->instance(WoobClient::class, new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A'],
        ]));

        $this->artisan('bank:sync', ['--account' => $accountA->id])->assertExitCode(0);
        $this->assertSame(1, Transaction::where('bank_account_id', $accountA->id)->count());
        $this->assertSame(0, Transaction::where('bank_account_id', $accountB->id)->count());

        Transaction::query()->delete();
        $this->artisan('bank:sync', ['--user' => $userB->id])->assertExitCode(0);
        $this->assertSame(0, Transaction::where('bank_account_id', $accountA->id)->count());
        $this->assertSame(1, Transaction::where('bank_account_id', $accountB->id)->count());
    }

    public function test_bank_sync_reports_woob_failures_with_a_failing_exit_code()
    {
        $this->accountFor(User::factory()->create());

        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('bank site unreachable');
        $this->app->instance(WoobClient::class, $fake);

        $this->artisan('bank:sync')->assertExitCode(1);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_bank_sync_with_no_accounts_is_a_successful_noop()
    {
        $this->artisan('bank:sync')->assertExitCode(0);
    }
}
