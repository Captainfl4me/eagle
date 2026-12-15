<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BankSyncService;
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

    private function service(array $ops, ?FakeWoobClient &$fake = null): BankSyncService
    {
        $fake = new FakeWoobClient($ops);

        return new BankSyncService($fake);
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
        $this->assertSame('CARD PAYMENT GROCERY', $expense->description);

        $income = Transaction::where('external_id', 'op2')->sole();
        $this->assertSame('1500.00', $income->amount);
        $this->assertTrue($income->is_credit);

        // The client was called with the account's own id/module/credentials and a per-account instance.
        $this->assertSame('73941722595', $fake->historyCalls[0]['account_id']);
        $this->assertSame('cragr', $fake->historyCalls[0]['module']);
        $this->assertSame(['login' => 'jane', 'password' => 's3cret'], $fake->historyCalls[0]['credentials']);
        $this->assertSame('eagle'.$account->id, $fake->historyCalls[0]['instance']);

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

    public function test_progress_callback_reports_treated_operations_live()
    {
        $account = $this->account();
        $ops = [];
        for ($i = 1; $i <= 12; $i++) {
            $ops[] = ['id' => "op$i", 'date' => '2026-01-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'amount' => -1, 'label' => "op $i"];
        }
        $service = $this->service($ops);

        $calls = [];
        $result = $service->syncAccount($account, function (int $treated, int $total) use (&$calls) {
            $calls[] = [$treated, $total];
        });

        $this->assertSame(['imported' => 12, 'skipped' => 0, 'total' => 12], $result);
        // Throttled: first operation, every 5th, and the last — all with the total.
        $this->assertSame(1, $calls[0][0]);
        $this->assertContains([5, 12], $calls);
        $this->assertContains([10, 12], $calls);
        $this->assertSame([12, 12], end($calls));
        $this->assertTrue(collect($calls)->every(fn (array $c) => $c[1] === 12));
    }

    public function test_progress_callback_counts_skipped_operations_as_treated()
    {
        $account = $this->account(['sync_since' => '2026-01-10']);
        $service = $this->service([
            ['id' => 'old', 'date' => '2026-01-01', 'amount' => -10, 'label' => 'Old'],
            ['id' => 'new', 'date' => '2026-01-15', 'amount' => -20, 'label' => 'New'],
        ]);

        $calls = [];
        $service->syncAccount($account, function (int $treated, int $total) use (&$calls) {
            $calls[] = [$treated, $total];
        });

        $this->assertSame([1, 2], $calls[0]);
        $this->assertSame([2, 2], end($calls));
    }

    public function test_sync_without_progress_callback_works_unchanged()
    {
        $account = $this->account();
        $service = $this->service([['id' => 'op1', 'date' => '2026-01-05', 'amount' => -10, 'label' => 'A']]);

        $result = $service->syncAccount($account);

        $this->assertSame(['imported' => 1, 'skipped' => 0, 'total' => 1], $result);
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
