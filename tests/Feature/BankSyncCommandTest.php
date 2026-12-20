<?php

namespace Tests\Feature;

use App\Models\BankAccount;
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
        return BankAccount::factory()->create(array_merge([
            'user_id' => $user->id,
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
        $this->assertSame(2, BankAccount::where('sync_status', 'done')->count());
        $this->assertSame(0, BankAccount::where('last_sync_failed', true)->count());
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
        $this->assertDatabaseHas('bank_accounts', [
            'sync_status' => 'failed',
            'last_sync_failed' => true,
        ]);
    }

    public function test_bank_sync_does_not_overlap_an_existing_claim()
    {
        $account = $this->accountFor(User::factory()->create(), [
            'sync_status' => 'running',
            'sync_claimed_at' => now(),
        ]);
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A'],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        $this->artisan('bank:sync')->assertExitCode(1);

        $this->assertSame(0, $fake->streamedOperations);
        $this->assertSame(0, Transaction::count());
        $this->assertSame('running', $account->fresh()->sync_status);
    }

    public function test_bank_sync_reclaims_an_interrupted_claim_and_full_retries()
    {
        config()->set('services.woob.claim_ttl', 60);
        $account = $this->accountFor(User::factory()->create(), [
            'sync_status' => 'running',
            'sync_claimed_at' => now()->subSeconds(61),
            'last_sync_failed' => true,
        ]);
        $ops = [];
        for ($i = 1; $i <= 12; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'amount' => -1, 'label' => "Op $i"];
            if ($i <= 10) {
                Transaction::create([
                    'bank_account_id' => $account->id,
                    'external_id' => "op$i",
                    'budget_id' => null,
                    'date' => '2026-01-01',
                    'amount' => 1,
                    'is_credit' => false,
                    'description' => 'Known',
                ]);
            }
        }
        $fake = new FakeWoobClient($ops);
        $this->app->instance(WoobClient::class, $fake);

        $this->artisan('bank:sync')->assertExitCode(0);

        $this->assertSame(12, $fake->streamedOperations);
        $this->assertSame(12, Transaction::count());
        $account = $account->fresh();
        $this->assertSame('done', $account->sync_status);
        $this->assertFalse($account->last_sync_failed);
        $this->assertNull($account->sync_claimed_at);
    }

    public function test_bank_sync_with_no_accounts_is_a_successful_noop()
    {
        $this->artisan('bank:sync')->assertExitCode(0);
    }
}
