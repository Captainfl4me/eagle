<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BankSyncService;
use App\Services\WoobException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWoobClient;
use Tests\TestCase;

class BankSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private function account(array $attributes = []): BankAccount
    {
        $user = User::factory()->create();

        return BankAccount::factory()->create(array_merge([
            'user_id' => $user->id,
            'backend' => 'cragr',
            'account_id' => '73941722595',
            'credentials' => ['login' => 'jane', 'password' => 's3cret'],
        ], $attributes));
    }

    private function service(array $ops, ?FakeWoobClient &$fake = null, int $knownStreak = 10, int $maxOperations = 200): BankSyncService
    {
        $fake = new FakeWoobClient($ops);

        return new BankSyncService($fake, maxOperations: $maxOperations, knownStreak: $knownStreak);
    }

    private function knownTransaction(BankAccount $account, string $externalId): void
    {
        Transaction::create([
            'bank_account_id' => $account->id,
            'external_id' => $externalId,
            'budget_id' => null,
            'date' => '2026-01-01',
            'amount' => 10,
            'is_credit' => false,
            'description' => 'Known operation',
        ]);
    }

    public function test_imports_operations_as_categorized_transactions()
    {
        $account = $this->account();
        $service = $this->service([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -42.50, 'label' => 'CARD PAYMENT GROCERY'],
            ['id' => 'op2', 'date' => '2026-01-20', 'amount' => 1500.00, 'label' => 'SALARY'],
        ], $fake);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 2, 'skipped' => 0, 'total' => 2], $result);

        $expense = Transaction::where('external_id', 'op1')->sole();
        $this->assertSame($account->id, $expense->bank_account_id);
        // Imported transactions start uncategorized; the user categorizes them later.
        $this->assertNull($expense->budget_id);
        $this->assertSame('2026-01-05', $expense->date->format('Y-m-d'));
        $this->assertSame('42.50', $expense->amount); // abs(), invariant amount > 0
        $this->assertFalse($expense->is_credit);
        $this->assertSame(Transaction::STATUS_COMPLETED, $expense->status);
        $this->assertSame(Transaction::TYPE_DEBIT, $expense->transaction_type);
        $this->assertSame('2026-01-05', $expense->actual_date->format('Y-m-d'));
        $this->assertSame('CARD PAYMENT GROCERY', $expense->description);

        $income = Transaction::where('external_id', 'op2')->sole();
        $this->assertSame('1500.00', $income->amount);
        $this->assertTrue($income->is_credit);
        $this->assertSame(Transaction::STATUS_COMPLETED, $income->status);
        $this->assertSame(Transaction::TYPE_CREDIT, $income->transaction_type);
        $this->assertSame('2026-01-20', $income->actual_date->format('Y-m-d'));

        // The client was called with the account's own id/module/credentials and a per-account instance.
        $this->assertSame('73941722595', $fake->streamCalls[0]['account_id']);
        $this->assertSame('cragr', $fake->streamCalls[0]['module']);
        $this->assertSame(['login' => 'jane', 'password' => 's3cret'], $fake->streamCalls[0]['credentials']);
        $this->assertSame('eagle'.$account->id, $fake->streamCalls[0]['instance']);
        $this->assertSame(201, $fake->streamCalls[0]['limit']); // cap + one truncation probe

        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_resync_is_idempotent_thanks_to_external_id_dedup()
    {
        $account = $this->account();
        $ops = [
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -20, 'label' => 'B'],
        ];
        $service = $this->service($ops);

        $first = $service->syncAccount($account);
        $second = $service->syncAccount($account);

        $this->assertSame(2, $first['imported']);
        $this->assertSame(0, $second['imported']);
        $this->assertSame(2, $second['skipped']);
        $this->assertSame(2, Transaction::count());
    }

    public function test_operations_without_id_fall_back_to_a_content_hash_and_still_dedup()
    {
        $account = $this->account();
        $ops = [['date' => '2026-01-05', 'amount' => -10, 'label' => 'NO ID OP']];
        $service = $this->service($ops);

        $service->syncAccount($account);
        $result = $service->syncAccount($account);

        $this->assertSame(0, $result['imported']);
        $this->assertSame(1, Transaction::count());
        $this->assertSame(hash('sha256', '2026-01-05|10|NO ID OP'), Transaction::sole()->external_id);
    }

    public function test_skips_operations_without_date_or_without_amount()
    {
        $account = $this->account();
        $service = $this->service([
            ['id' => 'op1', 'amount' => -10, 'label' => 'no date'],
            ['id' => 'op2', 'date' => '2026-01-05', 'amount' => 0, 'label' => 'zero amount'],
            ['id' => 'op3', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'ok'],
        ]);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 1, 'skipped' => 2, 'total' => 3], $result);
    }

    public function test_uses_raw_label_and_truncates_long_descriptions()
    {
        $account = $this->account();
        $service = $this->service([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'raw' => 'RAW LABEL FALLBACK'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -5, 'label' => str_repeat('x', 300)],
        ]);

        $service->syncAccount($account);

        $this->assertSame('RAW LABEL FALLBACK', Transaction::where('external_id', 'op1')->sole()->description);
        $this->assertSame(255, mb_strlen(Transaction::where('external_id', 'op2')->sole()->description));
    }

    public function test_sync_since_skips_operations_older_than_the_chosen_date()
    {
        $account = $this->account(['sync_since' => '2026-01-10']);
        $service = $this->service([
            ['id' => 'old', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'Old'],
            ['id' => 'new', 'date' => '2026-01-15', 'amount' => -20, 'label' => 'New'],
        ]);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 1, 'skipped' => 1, 'total' => 2], $result);
        $this->assertSame('new', Transaction::sole()->external_id);
    }

    public function test_sync_without_sync_since_imports_the_whole_history()
    {
        $account = $this->account();
        $service = $this->service([
            ['id' => 'old', 'date' => '2020-01-05', 'amount' => -10, 'label' => 'Old'],
            ['id' => 'new', 'date' => '2026-01-15', 'amount' => -20, 'label' => 'New'],
        ]);

        $result = $service->syncAccount($account);

        $this->assertSame(2, $result['imported']);
        $this->assertSame(2, Transaction::count());
    }

    public function test_progress_callback_reports_checked_and_imported_counts_live()
    {
        $account = $this->account();
        $ops = [];
        for ($i = 1; $i <= 12; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'amount' => -1, 'label' => "op $i"];
        }
        $service = $this->service($ops);

        $calls = [];
        $result = $service->syncAccount($account, function (int $checked, int $imported) use (&$calls) {
            $calls[] = [$checked, $imported];
        });

        $this->assertSame(['imported' => 12, 'skipped' => 0, 'total' => 12], $result);
        $this->assertSame(array_map(fn (int $i) => [$i, $i], range(1, 12)), $calls);
    }

    public function test_progress_callback_counts_skipped_operations_as_checked()
    {
        $account = $this->account(['sync_since' => '2026-01-10']);
        $service = $this->service([
            ['id' => 'old', 'date' => '2026-01-01', 'amount' => -10, 'label' => 'Old'],
            ['id' => 'new', 'date' => '2026-01-15', 'amount' => -20, 'label' => 'New'],
        ]);

        $calls = [];
        $service->syncAccount($account, function (int $checked, int $imported) use (&$calls) {
            $calls[] = [$checked, $imported];
        });

        $this->assertSame([1, 0], $calls[0]);
        $this->assertSame([2, 1], end($calls));
    }

    public function test_sync_without_progress_callback_works_unchanged()
    {
        $account = $this->account();
        $service = $this->service([['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A']]);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 1, 'skipped' => 0, 'total' => 1], $result);
    }

    public function test_stops_after_consecutive_known_operations_and_resets_on_new()
    {
        $account = $this->account();
        foreach (['known1', 'known2', 'known3'] as $id) {
            $this->knownTransaction($account, $id);
        }

        $service = $this->service([
            ['id' => 'new1', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'New 1'],
            ['id' => 'known1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'Known 1'],
            ['id' => 'new2', 'date' => '2026-01-04', 'amount' => -1, 'label' => 'New 2'],
            ['id' => 'known2', 'date' => '2026-01-03', 'amount' => -1, 'label' => 'Known 2'],
            ['id' => 'known3', 'date' => '2026-01-02', 'amount' => -1, 'label' => 'Known 3'],
            ['id' => 'beyond', 'date' => '2026-01-01', 'amount' => -1, 'label' => 'Beyond'],
        ], $fake, knownStreak: 2);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 2, 'skipped' => 3, 'total' => 5], $result);
        $this->assertSame(5, $fake->streamedOperations);
        $this->assertDatabaseMissing('transactions', ['external_id' => 'beyond']);
    }

    public function test_invalid_operations_reset_the_known_streak()
    {
        $account = $this->account();
        foreach (['known1', 'known2', 'known3'] as $id) {
            $this->knownTransaction($account, $id);
        }

        $service = $this->service([
            ['id' => 'known1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'Known 1'],
            ['id' => 'invalid', 'amount' => -1, 'label' => 'No date'],
            ['id' => 'known2', 'date' => '2026-01-03', 'amount' => -1, 'label' => 'Known 2'],
            ['id' => 'known3', 'date' => '2026-01-02', 'amount' => -1, 'label' => 'Known 3'],
            ['id' => 'beyond', 'date' => '2026-01-01', 'amount' => -1, 'label' => 'Beyond'],
        ], $fake, knownStreak: 2);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 0, 'skipped' => 4, 'total' => 4], $result);
        $this->assertSame(4, $fake->streamedOperations);
        $this->assertDatabaseMissing('transactions', ['external_id' => 'beyond']);
    }

    public function test_operations_before_sync_since_count_toward_the_known_streak()
    {
        $account = $this->account(['sync_since' => '2026-01-10']);
        $service = $this->service([
            ['id' => 'new', 'date' => '2026-01-15', 'amount' => -1, 'label' => 'New'],
            ['id' => 'old1', 'date' => '2026-01-09', 'amount' => -1, 'label' => 'Old 1'],
            ['id' => 'old2', 'date' => '2026-01-08', 'amount' => -1, 'label' => 'Old 2'],
            ['id' => 'beyond', 'date' => '2026-01-07', 'amount' => -1, 'label' => 'Beyond'],
        ], $fake, knownStreak: 2);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 1, 'skipped' => 2, 'total' => 3], $result);
        $this->assertSame(3, $fake->streamedOperations);
        $this->assertSame('new', Transaction::sole()->external_id);
    }

    public function test_hard_operation_cap_marks_sync_incomplete_when_history_continues()
    {
        $account = $this->account();
        $ops = [];
        for ($i = 1; $i <= 5; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-0'.$i, 'amount' => -1, 'label' => "Op $i"];
        }
        $service = $this->service($ops, $fake, maxOperations: 3);

        try {
            $service->syncAccount($account);
            $this->fail('Expected the truncated sync to fail.');
        } catch (WoobException $e) {
            $this->assertStringContainsString('sync is incomplete', $e->getMessage());
            $this->assertStringContainsString('Raise WOOB_MAX_OPERATIONS', $e->getMessage());
        }

        $this->assertSame(4, $fake->streamedOperations); // three imported + one truncation probe
        $this->assertSame(3, Transaction::count());
        $this->assertTrue($account->fresh()->last_sync_failed);
        $this->assertNull($account->fresh()->last_synced_at);
    }

    public function test_history_ending_exactly_at_the_cap_is_a_success()
    {
        $account = $this->account();
        $ops = [];
        for ($i = 1; $i <= 3; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-0'.$i, 'amount' => -1, 'label' => "Op $i"];
        }
        $service = $this->service($ops, $fake, maxOperations: 3);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 3, 'skipped' => 0, 'total' => 3], $result);
        $this->assertSame(3, $fake->streamedOperations);
        $this->assertSame(3, Transaction::count());
        $this->assertFalse($account->fresh()->last_sync_failed);
        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_cap_retry_disables_early_stop_and_a_raised_cap_imports_the_missing_tail()
    {
        $account = $this->account();
        $ops = [];
        for ($i = 1; $i <= 5; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-0'.$i, 'amount' => -1, 'label' => "Op $i"];
        }
        $service = $this->service($ops, $fake, knownStreak: 2, maxOperations: 3);

        try {
            $service->syncAccount($account);
            $this->fail('Expected the first capped sync to fail.');
        } catch (WoobException) {
            $this->assertTrue($account->fresh()->last_sync_failed);
        }

        // Even though two known operations would normally trigger the streak,
        // the failed cap attempt forces this retry through the truncation probe.
        try {
            $service->syncAccount($account->fresh());
            $this->fail('Expected the same cap to remain incomplete.');
        } catch (WoobException) {
            $this->assertSame(4, $fake->streamedOperations);
            $this->assertTrue($account->fresh()->last_sync_failed);
        }

        $service = $this->service($ops, $fake, knownStreak: 2, maxOperations: 5);
        $result = $service->syncAccount($account->fresh());

        $this->assertSame(['imported' => 2, 'skipped' => 3, 'total' => 5], $result);
        $this->assertSame(5, Transaction::count());
        $this->assertFalse($account->fresh()->last_sync_failed);
    }

    public function test_zero_known_streak_disables_early_stop()
    {
        $account = $this->account();
        $this->knownTransaction($account, 'known1');
        $service = $this->service([
            ['id' => 'known1', 'date' => '2026-01-02', 'amount' => -1, 'label' => 'Known'],
            ['id' => 'new1', 'date' => '2026-01-01', 'amount' => -1, 'label' => 'New'],
        ], $fake, knownStreak: 0);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 1, 'skipped' => 1, 'total' => 2], $result);
        $this->assertSame(2, $fake->streamedOperations);
    }

    public function test_retry_after_partial_failure_disables_early_stop_to_fill_missing_tail()
    {
        $account = $this->account();
        $ops = [];
        for ($i = 1; $i <= 12; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'amount' => -1, 'label' => "Op $i"];
        }
        $service = $this->service($ops, $fake); // Default streak: 10.
        $fake->exception = new WoobException('stream lost');
        $fake->exceptionAfter = 10;

        try {
            $service->syncAccount($account);
            $this->fail('Expected the stream to fail.');
        } catch (WoobException $e) {
            $this->assertSame('stream lost', $e->getMessage());
        }

        $this->assertSame(10, Transaction::count());
        $this->assertTrue($account->fresh()->last_sync_failed);
        $account->update(['sync_status' => 'failed', 'last_sync_failed' => true]);

        $fake->exception = null;
        $fake->exceptionAfter = null;
        $result = $service->syncAccount($account);

        // The first 10 are now known, but the failed status forces the retry
        // through them so op11 and op12 are not permanently skipped.
        $this->assertSame(['imported' => 2, 'skipped' => 10, 'total' => 12], $result);
        $this->assertSame(12, $fake->streamedOperations);
        $this->assertSame(12, Transaction::count());
        $this->assertFalse($account->fresh()->last_sync_failed);
    }

    public function test_failure_flag_marks_the_attempt_until_confirmed_completion()
    {
        $account = $this->account();
        $service = $this->service([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'One'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'Two'],
        ], $fake);
        $duringAttempt = [];
        $fake->afterOperation = function () use ($account, &$duringAttempt): void {
            $duringAttempt[] = $account->fresh()->last_sync_failed;
        };

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 2, 'skipped' => 0, 'total' => 2], $result);
        $this->assertSame([true, true], $duringAttempt);
        $this->assertFalse($account->fresh()->last_sync_failed);
    }

    public function test_empty_first_sync_is_allowed()
    {
        $account = $this->account();
        $service = $this->service([], $fake);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 0, 'skipped' => 0, 'total' => 0], $result);
        $this->assertSame(0, $fake->streamedOperations);
        $this->assertFalse($account->fresh()->last_sync_failed);
        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_zero_operations_after_failure_recovers_when_no_transactions_exist()
    {
        $account = $this->account(['last_sync_failed' => true]);
        $service = $this->service([], $fake);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 0, 'skipped' => 0, 'total' => 0], $result);
        $this->assertFalse($account->fresh()->last_sync_failed);
        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_zero_operations_with_existing_transactions_is_not_a_success()
    {
        $account = $this->account();
        $this->knownTransaction($account, 'known1');
        $service = $this->service([], $fake);

        try {
            $service->syncAccount($account);
            $this->fail('Expected an unconfirmed empty response to fail.');
        } catch (WoobException $e) {
            $this->assertStringContainsString('no operations', $e->getMessage());
        }

        $this->assertTrue($account->fresh()->last_sync_failed);
        $this->assertSame(1, Transaction::count());
    }

    public function test_sync_does_not_touch_budget_months()
    {
        $account = $this->account();
        $service = $this->service([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A'],
        ]);

        $service->syncAccount($account);

        $this->assertDatabaseCount('budget_months', 0);
    }
}
