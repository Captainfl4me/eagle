<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\Transaction;
use App\Models\User;
use App\Services\WoobClient;
use App\Services\WoobException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWoobClient;
use Tests\TestCase;

class BankAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $budget;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->budget = Budget::factory()->create(['user_id' => $this->user->id, 'name' => 'Groceries']);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Everyday checking',
            'backend' => 'cragr',
            'account_id' => '73941722595',
            'default_budget_id' => $this->budget->id,
            'login' => 'jane',
            'password' => 's3cret',
            'extra_options' => null,
        ], $overrides);
    }

    public function test_bank_account_pages_require_authentication()
    {
        $this->get(route('bank-accounts.index'))->assertRedirect(route('login'));
        $this->get(route('bank-accounts.create'))->assertRedirect(route('login'));
        $this->post(route('bank-accounts.store'), [])->assertRedirect(route('login'));
        $this->post(route('bank-accounts.accounts'), [])->assertRedirect(route('login'));
    }

    public function test_index_lists_only_the_users_own_accounts()
    {
        $other = User::factory()->create();
        BankAccount::factory()->create(['user_id' => $this->user->id, 'name' => 'My checking']);
        BankAccount::factory()->create(['user_id' => $other->id, 'name' => 'Other secret account']);

        $response = $this->actingAs($this->user)->get(route('bank-accounts.index'));

        $response->assertOk();
        $response->assertSee('My checking');
        $response->assertDontSee('Other secret account');
    }

    public function test_store_creates_account_with_credentials_encrypted_at_rest()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'extra_options' => "website = https://bank.example\n# comment\n",
        ]));

        $response->assertRedirect(route('bank-accounts.index'));
        $account = BankAccount::sole();
        $this->assertSame($this->user->id, $account->user_id);
        $this->assertSame('cragr', $account->backend);
        $this->assertSame($this->budget->id, $account->default_budget_id);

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

    public function test_store_without_credentials_saves_null_for_host_config_fallback()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'login' => '', 'password' => '', 'extra_options' => '',
        ]))->assertRedirect(route('bank-accounts.index'));

        $this->assertNull(BankAccount::sole()->credentials);
    }

    public function test_store_rejects_invalid_backend_and_option_like_account_id()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload(['backend' => 'bad;rm']))
            ->assertSessionHasErrors('backend');
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload(['account_id' => '-rf /']))
            ->assertSessionHasErrors('account_id');

        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_store_rejects_another_users_budget_and_duplicates()
    {
        $otherBudget = Budget::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload(['default_budget_id' => $otherBudget->id]))
            ->assertSessionHasErrors('default_budget_id');

        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload());
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload())
            ->assertSessionHasErrors('account_id');

        $this->assertSame(1, BankAccount::count());
    }

    public function test_destroy_is_owner_scoped()
    {
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $otherAccount = BankAccount::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->user)->delete(route('bank-accounts.destroy', $otherAccount->id))->assertNotFound();
        $this->actingAs($this->user)->delete(route('bank-accounts.destroy', $account->id))
            ->assertRedirect(route('bank-accounts.index'));

        $this->assertDatabaseMissing('bank_accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('bank_accounts', ['id' => $otherAccount->id]);
    }

    public function test_sync_endpoint_imports_transactions_with_faked_woob()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -42.50, 'label' => 'GROCERY STORE'],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'default_budget_id' => $this->budget->id,
        ]);

        $response = $this->actingAs($this->user)->post(route('bank-accounts.sync', $account->id));

        $response->assertRedirect(route('bank-accounts.index'));
        $response->assertSessionHas('status');
        $this->assertStringContainsString('1 imported', session('status'));

        $transaction = Transaction::sole();
        $this->assertSame($account->id, $transaction->bank_account_id);
        $this->assertSame('op1', $transaction->external_id);
        $this->assertSame('42.50', $transaction->amount);
        $this->assertSame($this->budget->id, $transaction->budget_id);
        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_sync_is_owner_scoped_and_surfaces_woob_errors()
    {
        $otherAccount = BankAccount::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->actingAs($this->user)->post(route('bank-accounts.sync', $otherAccount->id))->assertNotFound();

        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('woob exploded');
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id, 'default_budget_id' => $this->budget->id]);
        $this->actingAs($this->user)->post(route('bank-accounts.sync', $account->id))
            ->assertSessionHasErrors('sync');

        $this->assertDatabaseCount('transactions', 0);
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
        ]);

        $response->assertOk()->assertJsonPath('accounts.0.account_id', '73941722595');
        $this->assertDatabaseCount('bank_accounts', 0); // helper never persists
    }

    public function test_accounts_endpoint_returns_422_on_woob_failure_or_bad_input()
    {
        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('bad credentials');
        $this->app->instance(WoobClient::class, $fake);

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), [
            'backend' => 'cragr', 'login' => 'jane', 'password' => 'wrong',
        ])->assertStatus(422)->assertJsonPath('error', 'bad credentials');

        $this->actingAs($this->user)->postJson(route('bank-accounts.accounts'), [
            'backend' => 'bad;rm',
        ])->assertStatus(422)->assertJsonValidationErrors('backend');
    }
}
