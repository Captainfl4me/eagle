<?php

namespace Tests\Feature;

use App\Jobs\SyncBankAccount;
use App\Models\BankAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BankSyncService;
use App\Services\WoobClient;
use App\Services\WoobException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeWoobClient;
use Tests\TestCase;

class BankAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'account_selection' => json_encode([['id' => '73941722595', 'label' => 'Everyday checking']]),
            'backend' => 'cragr',
            'login' => 'jane',
            'password' => 's3cret',
            'module_options' => ['website' => 'www.ca-paris.fr'],
            'extra_options' => null,
        ], $overrides);
    }

    public function test_bank_account_pages_require_authentication()
    {
        $this->get(route('bank-accounts.statuses'))->assertRedirect(route('login'));
        $this->get(route('bank-accounts.create'))->assertRedirect(route('login'));
        $this->get(route('bank-accounts.edit', 1))->assertRedirect(route('login'));
        $this->post(route('bank-accounts.store'), [])->assertRedirect(route('login'));
        $this->patch(route('bank-accounts.update', 1), [])->assertRedirect(route('login'));
        $this->post(route('bank-accounts.accounts'), [])->assertRedirect(route('login'));
    }

    public function test_profile_page_lists_only_the_users_own_bank_accounts()
    {
        $other = User::factory()->create();
        BankAccount::factory()->create(['user_id' => $this->user->id, 'name' => 'My checking']);
        BankAccount::factory()->create(['user_id' => $other->id, 'name' => 'Other secret account']);

        $response = $this->actingAs($this->user)->get(route('profile'));

        $response->assertOk();
        $response->assertSee('Bank accounts', false);
        $response->assertSee('My checking');
        $response->assertDontSee('Other secret account');
        $response->assertSee('css/ui.css', false);
        $response->assertSee('js/sync-status.js', false);
    }

    public function test_create_page_shows_backend_dropdown_with_installed_modules()
    {
        $this->app->instance(WoobClient::class, new FakeWoobClient(modules: [
            ['name' => 'ing', 'description' => 'ING bank'],
            ['name' => 'cragr', 'description' => 'Credit Agricole'],
        ]));

        $response = $this->actingAs($this->user)->get(route('bank-accounts.create'));

        $response->assertOk();
        $this->assertTrue(config('woob_modules.cragr.website.required'));
        $this->assertCount(39, config('woob_modules.cragr.website.choices'));
        $response->assertSee('<select name="backend"', false);
        $response->assertSee('value="cragr"', false);
        $response->assertSee('data-module-options-for="cragr"', false);
        $response->assertSee('name="module_options[website]"', false);
        $response->assertSee('value="www.ca-paris.fr"', false);
        $response->assertSee('Credit Agricole');
        $response->assertSee('enter manually', false);
        // Account picker: Check connection button, advanced options collapsed by default.
        $response->assertSee('Check connection', false);
        $response->assertSee('Advanced — extra module options', false);
        $response->assertSee('<details id="advanced-options">', false);
        $response->assertSee('js/bank-accounts.js', false);
        // "Import transactions since" picker.
        $response->assertSee('name="sync_since"', false);
        $response->assertSee('css/ui.css', false);
        foreach ([
            'id="backend-manual-toggle" class="link text-sm"',
            'Advanced — extra module options',
            'id="check-connection"',
            'id="account-id-manual" class="link"',
            'class="btn-primary">Add bank account',
        ] as $needle) {
            $response->assertSee($needle, false);
        }
    }

    public function test_create_page_has_no_account_id_or_name_input()
    {
        $this->app->instance(WoobClient::class, new FakeWoobClient(modules: [['name' => 'cragr', 'description' => '']]));

        $response = $this->actingAs($this->user)->get(route('bank-accounts.create'));

        // The name comes from the picked woob account and the account ids only exist
        // at runtime (cards or manual input), both maintained by public/js/bank-accounts.js.
        $response->assertSee('<input type="hidden" name="account_selection"', false);
        $response->assertDontSee('type="text" name="name"', false);
        $response->assertDontSee('name="account_id"', false);
    }

    public function test_create_page_falls_back_to_text_input_when_modules_cannot_be_listed()
    {
        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('woob binary not found — install woob');
        $this->app->instance(WoobClient::class, $fake);

        $response = $this->actingAs($this->user)->get(route('bank-accounts.create'));

        $response->assertOk();
        $response->assertSee('<input type="text" name="backend"', false);
        $response->assertDontSee('<select name="backend"', false);
    }

    public function test_create_page_preserves_a_manual_backend_missing_from_the_module_list()
    {
        $this->app->instance(WoobClient::class, new FakeWoobClient(modules: [
            ['name' => 'other', 'description' => 'Other module'],
        ]));

        $response = $this->actingAs($this->user)
            ->withSession(['_old_input' => [
                'backend' => 'cragr',
                'login' => 'jane',
                'module_options' => ['website' => 'www.ca-paris.fr'],
            ]])
            ->get(route('bank-accounts.create'));

        $response->assertOk();
        $response->assertSee('<input type="text" name="backend" id="backend" value="cragr"', false);
        $response->assertDontSee('<select name="backend"', false);
        $response->assertSee('data-module-options-for="cragr" class="grid gap-4 sm:grid-cols-2"', false);
        $response->assertSee('<option value="www.ca-paris.fr" selected>', false);
    }

    public function test_create_page_handles_a_non_string_old_backend()
    {
        $this->app->instance(WoobClient::class, new FakeWoobClient(modules: [
            ['name' => 'other', 'description' => 'Other module'],
        ]));

        $response = $this->actingAs($this->user)
            ->withSession(['_old_input' => ['backend' => ['cragr']]])
            ->get(route('bank-accounts.create'));

        $response->assertOk();
        $response->assertSee('<select name="backend"', false);
        $response->assertDontSee('<input type="text" name="backend"', false);
    }

    public function test_store_creates_account_with_credentials_encrypted_at_rest()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'module_options' => [],
            'extra_options' => "website = https://bank.example\n# comment\n",
        ]));

        $response->assertRedirect(route('profile'));
        $account = BankAccount::sole();
        $this->assertSame($this->user->id, $account->user_id);
        $this->assertSame('cragr', $account->backend);
        // The name comes from the picked woob account's label.
        $this->assertSame('Everyday checking', $account->name);

        // The cast decrypts transparently...
        $this->assertSame([
            'login' => 'jane',
            'password' => 's3cret',
            'website' => 'https://bank.example',
        ], $account->credentials);

        // ...but the raw column is ciphertext, not plaintext.
        $raw = DB::table('bank_accounts')->where('id', $account->id)->value('credentials');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('s3cret', $raw);
        $this->assertStringNotContainsString('jane', $raw);
    }

    public function test_store_accepts_adaptive_module_options()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'module_options' => ['website' => 'www.ca-paris.fr'],
        ]));

        $response->assertRedirect(route('profile'));
        $this->assertSame('www.ca-paris.fr', BankAccount::sole()->credentials['website']);
    }

    public function test_extra_options_override_adaptive_module_options()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'extra_options' => 'website=www.ca-normandie.fr',
        ]));

        $response->assertRedirect(route('profile'));
        $this->assertSame('www.ca-normandie.fr', BankAccount::sole()->credentials['website']);
    }

    public function test_store_requires_adaptive_module_options_when_credentials_are_provided()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'module_options' => [],
        ]))->assertSessionHasErrors('module_options.website');

        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_store_rejects_adaptive_module_options_without_credentials()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'login' => '',
            'password' => '',
            'module_options' => ['website' => 'www.ca-paris.fr'],
            'extra_options' => '',
        ]))->assertSessionHasErrors('module_options');

        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_store_rejects_an_adaptive_module_option_outside_its_choices()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'module_options' => ['website' => 'https://bank.example'],
        ]))->assertSessionHasErrors('module_options.website');

        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_store_creates_multiple_accounts_at_once_with_woob_labels()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'account_selection' => json_encode([
                ['id' => '111', 'label' => 'Checking'],
                ['id' => '222', 'label' => 'Savings'],
                ['id' => '333', 'label' => ''],
            ]),
        ]));

        $response->assertRedirect(route('profile'));
        $response->assertSessionHas('status');
        $this->assertStringContainsString('Added 3 bank accounts', session('status'));

        $this->assertSame('Checking', BankAccount::where('account_id', '111')->sole()->name);
        $this->assertSame('Savings', BankAccount::where('account_id', '222')->sole()->name);
        // No woob label: the account is named after its id.
        $this->assertSame('333', BankAccount::where('account_id', '333')->sole()->name);
    }

    public function test_store_without_credentials_saves_null_for_host_config_fallback()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'login' => '', 'password' => '', 'module_options' => [], 'extra_options' => '',
        ]))->assertRedirect(route('profile'));

        $this->assertNull(BankAccount::sole()->credentials);
    }

    public function test_store_rejects_invalid_backend_and_option_like_account_id()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload(['backend' => 'bad;rm']))
            ->assertSessionHasErrors('backend');
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'account_selection' => json_encode([['id' => '-rf /', 'label' => 'nope']]),
        ]))->assertSessionHasErrors('account_selection');
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'account_selection' => json_encode([]),
        ]))->assertSessionHasErrors('account_selection');
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'module_options' => ['unknown' => 'value'],
        ]))->assertSessionHasErrors('module_options');

        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_store_rejects_duplicates()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload());
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload())
            ->assertSessionHasErrors('account_selection');

        $this->assertSame(1, BankAccount::count());
    }

    public function test_store_accepts_an_import_since_date()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'sync_since' => '2026-01-01',
        ]))->assertRedirect(route('profile'));

        $account = BankAccount::sole();
        $this->assertSame('2026-01-01', $account->sync_since->format('Y-m-d'));

        // Invalid date rejected.
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'account_selection' => json_encode([['id' => '999', 'label' => 'x']]),
            'sync_since' => 'not-a-date',
        ]))->assertSessionHasErrors('sync_since');
    }

    public function test_rename_is_owner_scoped()
    {
        $account = BankAccount::factory()->create(['user_id' => $this->user->id, 'name' => 'Old label']);
        $otherAccount = BankAccount::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->get(route('bank-accounts.edit', $otherAccount->id))->assertNotFound();
        $this->actingAs($this->user)->patch(route('bank-accounts.update', $otherAccount->id), ['name' => 'X'])->assertNotFound();

        $this->actingAs($this->user)->get(route('bank-accounts.edit', $account->id))
            ->assertOk()
            ->assertSee('Old label');
        $this->actingAs($this->user)->patch(route('bank-accounts.update', $account->id), ['name' => 'New label'])
            ->assertRedirect(route('profile'));
        $this->assertSame('New label', $account->fresh()->name);

        $this->actingAs($this->user)->patch(route('bank-accounts.update', $account->id), ['name' => ''])
            ->assertSessionHasErrors('name');
        $this->assertSame('New label', $account->fresh()->name);
    }

    public function test_destroy_is_owner_scoped()
    {
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $otherAccount = BankAccount::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->delete(route('bank-accounts.destroy', $otherAccount->id))->assertNotFound();
        $this->actingAs($this->user)->delete(route('bank-accounts.destroy', $account->id))
            ->assertRedirect(route('profile'));

        $this->assertDatabaseMissing('bank_accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('bank_accounts', ['id' => $otherAccount->id]);
    }

    public function test_sync_endpoint_queues_the_job_and_sets_progress_status()
    {
        Queue::fake();

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)->post(route('bank-accounts.sync', $account->id));

        $response->assertRedirect(route('profile'));
        $response->assertSessionHas('status');
        Queue::assertPushed(SyncBankAccount::class, fn (SyncBankAccount $job) => $job->accountId === $account->id);
        $this->assertSame('queued', $account->fresh()->sync_status);

        // Nothing imported synchronously: the worker does it.
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_sync_endpoint_is_owner_scoped()
    {
        Queue::fake();
        $otherAccount = BankAccount::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->post(route('bank-accounts.sync', $otherAccount->id))->assertNotFound();

        Queue::assertNotPushed(SyncBankAccount::class);
    }

    public function test_sync_endpoint_rejects_a_sync_already_in_progress()
    {
        Queue::fake();
        $account = BankAccount::factory()->create(['user_id' => $this->user->id, 'sync_status' => 'running']);

        $response = $this->actingAs($this->user)->post(route('bank-accounts.sync', $account->id));

        $response->assertRedirect(route('profile'));
        $response->assertSessionHas('status', "A sync is already in progress for this bank account ({$account->name}).");
        Queue::assertNotPushed(SyncBankAccount::class);
        $this->assertSame('running', $account->fresh()->sync_status);
    }

    public function test_stale_sync_claim_is_visible_and_reclaimable()
    {
        config()->set('services.woob.claim_ttl', 60);
        Queue::fake();
        $account = BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'sync_status' => 'running',
            'sync_result' => '10 operations checked · 4 new',
            'sync_claimed_at' => now()->subSeconds(61),
            'last_sync_failed' => true,
        ]);

        $this->actingAs($this->user)
            ->get(route('bank-accounts.statuses'))
            ->assertOk()
            ->assertJsonPath('accounts.0.claim_stale', true);
        $this->actingAs($this->user)
            ->get(route('profile'))
            ->assertSee('previous sync was interrupted · sync again');

        $this->actingAs($this->user)
            ->post(route('bank-accounts.sync', $account->id))
            ->assertRedirect(route('profile'));

        Queue::assertPushed(SyncBankAccount::class, fn (SyncBankAccount $job) => $job->accountId === $account->id);
        $account = $account->fresh();
        $this->assertSame('queued', $account->sync_status);
        $this->assertTrue($account->last_sync_failed);
        $this->assertNotNull($account->sync_claimed_at);
        $this->assertFalse($account->syncClaimIsStale());
    }

    public function test_sync_job_imports_transactions_and_reports_done()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -42.50, 'label' => 'GROCERY STORE'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'TWO'],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $account = $account->fresh();
        $this->assertSame('done', $account->sync_status);
        $this->assertSame('imported 2, already known 0 (of 2)', $account->sync_result);
        $this->assertNotNull($account->last_synced_at);

        $this->assertSame(2, Transaction::count());
        $transaction = Transaction::where('external_id', 'op1')->sole();
        $this->assertSame($account->id, $transaction->bank_account_id);
        $this->assertNull($transaction->budget_id); // uncategorized until the user categorizes it
    }

    public function test_sync_job_updates_live_checked_and_new_counter_during_stream()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'ONE'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'TWO'],
            ['id' => 'op3', 'date' => '2026-01-07', 'amount' => -1, 'label' => 'THREE'],
        ]);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $snapshots = [];
        $fake->afterOperation = function () use ($account, &$snapshots): void {
            $snapshots[] = $account->fresh()->sync_result;
        };
        $this->app->instance(WoobClient::class, $fake);

        $job = new class($account->id) extends SyncBankAccount
        {
            protected function progressInterval(): float
            {
                return 0.0; // Pin every-operation updates for the live-counter contract.
            }
        };
        $job->handle(app(BankSyncService::class));

        $this->assertSame([
            '1 operation checked · 1 new',
            '2 operations checked · 2 new',
            '3 operations checked · 3 new',
        ], $snapshots);
    }

    public function test_sync_job_throttles_fast_progress_writes()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'ONE'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'TWO'],
            ['id' => 'op3', 'date' => '2026-01-07', 'amount' => -1, 'label' => 'THREE'],
        ]);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $snapshots = [];
        $fake->afterOperation = function () use ($account, &$snapshots): void {
            $snapshots[] = $account->fresh()->sync_result;
        };
        $this->app->instance(WoobClient::class, $fake);

        $job = new class($account->id) extends SyncBankAccount
        {
            protected function progressInterval(): float
            {
                return 3600.0;
            }
        };
        $job->handle(app(BankSyncService::class));

        $this->assertSame([
            '1 operation checked · 1 new',
            '1 operation checked · 1 new',
            '1 operation checked · 1 new',
        ], $snapshots);
        $this->assertSame('imported 3, already known 0 (of 3)', $account->fresh()->sync_result);
    }

    public function test_sync_job_reports_an_incomplete_sync_when_the_cap_is_reached()
    {
        config()->set('services.woob.max_operations', 2);
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'ONE'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'TWO'],
            ['id' => 'op3', 'date' => '2026-01-07', 'amount' => -1, 'label' => 'THREE'],
        ]);
        $this->app->instance(WoobClient::class, $fake);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $account = $account->fresh();
        $this->assertSame('failed', $account->sync_status);
        $this->assertStringContainsString('sync is incomplete', $account->sync_result);
        $this->assertStringContainsString('partial import: 2 new (2 checked)', $account->sync_result);
        $this->assertTrue($account->last_sync_failed);
        $this->assertSame(2, Transaction::count());
    }

    public function test_sync_job_reports_partial_import_when_stream_fails()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -1, 'label' => 'ONE'],
            ['id' => 'op2', 'date' => '2026-01-06', 'amount' => -1, 'label' => 'TWO'],
        ]);
        $fake->exception = new WoobException('stream lost');
        $fake->exceptionAfter = 1;
        $this->app->instance(WoobClient::class, $fake);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $account = $account->fresh();
        $this->assertSame('failed', $account->sync_status);
        $this->assertSame('stream lost — partial import: 1 new (1 checked)', $account->sync_result);
        $this->assertSame(1, Transaction::count());
    }

    public function test_sync_retry_through_controller_after_failure_reaches_operations_beyond_known_streak()
    {
        $account = BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'sync_status' => 'failed',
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
        config()->set('queue.default', 'sync');

        $this->actingAs($this->user)
            ->post(route('bank-accounts.sync', $account->id))
            ->assertRedirect(route('profile'));

        $account = $account->fresh();
        $this->assertSame('done', $account->sync_status);
        $this->assertSame('imported 2, already known 10 (of 12)', $account->sync_result);
        $this->assertSame(12, $fake->streamedOperations);
        $this->assertSame(12, Transaction::count());
        $this->assertFalse($account->last_sync_failed);
    }

    public function test_sync_job_records_woob_failures_on_the_account()
    {
        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('woob exploded');
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $account = $account->fresh();
        $this->assertSame('failed', $account->sync_status);
        $this->assertSame('woob exploded', $account->sync_result);
        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_sync_job_hints_at_re_adding_the_account_when_woob_cannot_find_it()
    {
        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('Error(eagle6): Account not found');
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        (new SyncBankAccount($account->id))->handle(app(BankSyncService::class));

        $account = $account->fresh();
        $this->assertSame('failed', $account->sync_status);
        $this->assertStringContainsString('Account not found', $account->sync_result);
        $this->assertStringContainsString('remove and re-add', $account->sync_result);
    }

    public function test_sync_job_ignores_deleted_accounts()
    {
        $this->app->instance(WoobClient::class, new FakeWoobClient);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $id = $account->id;
        $account->delete();

        (new SyncBankAccount($id))->handle(app(BankSyncService::class));

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_statuses_endpoint_returns_only_own_accounts_progress()
    {
        $account = BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'sync_status' => 'done',
            'sync_result' => 'imported 2, already known 0 (of 2)',
            'last_synced_at' => now(),
        ]);
        BankAccount::factory()->create([
            'user_id' => User::factory()->create()->id,
            'sync_status' => 'running',
        ]);

        $response = $this->actingAs($this->user)->get(route('bank-accounts.statuses'));

        $response->assertOk();
        $this->assertCount(1, $response->json('accounts'));
        $this->assertSame($account->id, $response->json('accounts.0.id'));
        $this->assertSame('done', $response->json('accounts.0.status'));
        $this->assertSame('imported 2, already known 0 (of 2)', $response->json('accounts.0.result'));
        $this->assertNotNull($response->json('accounts.0.synced_at'));
    }

    public function test_accounts_endpoint_lists_accounts_without_saving_credentials()
    {
        $fake = new FakeWoobClient([], [
            ['id' => '73941722595@eagle_preview', 'account_id' => '73941722595', 'label' => 'Checking', 'balance' => 100],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        $response = $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), [
            'backend' => 'cragr',
            'login' => 'jane',
            'password' => 's3cret',
            'module_options' => ['website' => 'www.ca-paris.fr'],
        ]);

        $response->assertOk()->assertJsonPath('accounts.0.account_id', '73941722595');
        $this->assertSame('www.ca-paris.fr', $fake->accountCalls[0]['credentials']['website']);
        $this->assertDatabaseCount('bank_accounts', 0); // helper never persists
    }

    public function test_accounts_endpoint_rejects_missing_or_invalid_adaptive_module_options()
    {
        $fake = new FakeWoobClient;
        $this->app->instance(WoobClient::class, $fake);
        $payload = [
            'backend' => 'cragr',
            'login' => 'jane',
            'password' => 's3cret',
        ];

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('module_options.website');
        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload + [
            'module_options' => ['website' => 'https://bank.example'],
        ])->assertStatus(422)->assertJsonValidationErrors('module_options.website');

        $response = $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload + [
            'module_options' => ['website' => str_repeat('a', 256)],
        ]);
        $response->assertStatus(422)->assertJsonValidationErrors('module_options.website');
        $message = $response->json('errors')['module_options.website'][0];
        $this->assertStringContainsString('Regional branch', $message);
        $this->assertStringNotContainsString('module_options.website', $message);

        $frenchResponse = $this->actingAs($this->user)
            ->withSession(['locale' => 'fr'])
            ->postJson(route('bank-accounts.accounts'), $payload + [
                'module_options' => ['website' => str_repeat('a', 256)],
            ]);
        $frenchResponse->assertStatus(422)->assertJsonValidationErrors('module_options.website');
        $frenchMessage = $frenchResponse->json('errors')['module_options.website'][0];
        $this->assertStringContainsString('Caisse régionale', $frenchMessage);

        $this->assertSame([], $fake->accountCalls);
    }

    public function test_accounts_endpoint_rejects_adaptive_module_options_without_credentials()
    {
        $fake = new FakeWoobClient;
        $this->app->instance(WoobClient::class, $fake);

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), [
            'backend' => 'cragr',
            'login' => '',
            'password' => '',
            'module_options' => ['website' => 'www.ca-paris.fr'],
            'extra_options' => '',
        ])->assertStatus(422)->assertJsonValidationErrors('module_options');

        $this->assertSame([], $fake->accountCalls);
    }

    public function test_accounts_endpoint_extra_options_use_the_last_occurrence()
    {
        $fake = new FakeWoobClient;
        $this->app->instance(WoobClient::class, $fake);
        $payload = [
            'backend' => 'cragr',
            'login' => 'jane',
            'password' => 's3cret',
            'module_options' => ['website' => 'www.ca-paris.fr'],
            'extra_options' => "website=www.ca-paris.fr\nwebsite=www.ca-normandie.fr",
        ];

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload)
            ->assertOk();
        $this->assertSame('www.ca-normandie.fr', $fake->accountCalls[0]['credentials']['website']);

        $payload['extra_options'] = "website=www.ca-normandie.fr\nwebsite=";
        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('module_options.website');
        $this->assertCount(1, $fake->accountCalls);
    }

    public function test_accounts_endpoint_credential_presence_matches_trimmed_client_semantics()
    {
        $fake = new FakeWoobClient;
        $this->app->instance(WoobClient::class, $fake);
        $payload = [
            'backend' => 'cragr',
            'login' => '0',
            'password' => '',
            'module_options' => ['website' => 'www.ca-paris.fr'],
            'extra_options' => '',
        ];

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload)
            ->assertOk();
        $this->assertSame('0', $fake->accountCalls[0]['credentials']['login']);

        $payload['login'] = ' ';
        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('module_options');
        $this->assertCount(1, $fake->accountCalls);
    }

    public function test_accounts_endpoint_returns_422_on_woob_failure_or_bad_input()
    {
        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('bad credentials');
        $this->app->instance(WoobClient::class, $fake);

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), [
            'backend' => 'cragr', 'login' => 'jane', 'password' => 'wrong',
            'module_options' => ['website' => 'www.ca-paris.fr'],
        ])->assertStatus(422)->assertJsonPath('error', 'bad credentials');

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), [
            'backend' => 'bad;rm',
        ])->assertStatus(422)->assertJsonValidationErrors('backend');
    }
}
