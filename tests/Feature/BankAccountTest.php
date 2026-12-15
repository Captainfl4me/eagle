<?php

namespace Tests\Feature;

use App\Models\BankAccount;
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
            'extra_options' => null,
        ], $overrides);
    }

    public function test_bank_account_pages_require_authentication()
    {
        $this->get(route('bank-accounts.index'))->assertRedirect(route('login'));
        $this->get(route('bank-accounts.create'))->assertRedirect(route('login'));
        $this->get(route('bank-accounts.edit', 1))->assertRedirect(route('login'));
        $this->post(route('bank-accounts.store'), [])->assertRedirect(route('login'));
        $this->patch(route('bank-accounts.update', 1), [])->assertRedirect(route('login'));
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

    public function test_create_page_shows_backend_dropdown_with_installed_modules()
    {
        $this->app->instance(WoobClient::class, new FakeWoobClient(modules: [
            ['name' => 'ing', 'description' => 'ING bank'],
            ['name' => 'cragr', 'description' => 'Credit Agricole'],
        ]));

        $response = $this->actingAs($this->user)->get(route('bank-accounts.create'));

        $response->assertOk();
        $response->assertSee('<select name="backend"', false);
        $response->assertSee('value="cragr"', false);
        $response->assertSee('Credit Agricole');
        $response->assertSee('enter manually', false);
        // Account picker: Check connection button, advanced options collapsed by default.
        $response->assertSee('Check connection', false);
        $response->assertSee('Advanced — extra module options', false);
        $response->assertSee('<details id="advanced-options">', false);
        $response->assertSee('js/bank-accounts.js', false);
        // Affordances: ui.css loaded, pointer-cursor class on the interactive elements
        // (enter manually, Advanced summary, Check connection, enter id manually, Add bank account).
        $response->assertSee('css/ui.css', false);
        foreach ([
            'id="backend-manual-toggle" class="text-xs text-primary hover:underline clickable"',
            'select-none clickable">Advanced',
            'text-sm clickable">Check connection',
            'id="account-id-manual" class="text-primary hover:underline clickable"',
            'transition-colors clickable">Add bank account',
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

    public function test_store_creates_account_with_credentials_encrypted_at_rest()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'extra_options' => "website = https://bank.example\n# comment\n",
        ]));

        $response->assertRedirect(route('bank-accounts.index'));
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

    public function test_store_creates_multiple_accounts_at_once_with_woob_labels()
    {
        $response = $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload([
            'account_selection' => json_encode([
                ['id' => '111', 'label' => 'Checking'],
                ['id' => '222', 'label' => 'Savings'],
                ['id' => '333', 'label' => ''],
            ]),
        ]));

        $response->assertRedirect(route('bank-accounts.index'));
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
            'login' => '', 'password' => '', 'extra_options' => '',
        ]))->assertRedirect(route('bank-accounts.index'));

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

        $this->assertDatabaseCount('bank_accounts', 0);
    }

    public function test_store_rejects_duplicates()
    {
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload());
        $this->actingAs($this->user)->post(route('bank-accounts.store'), $this->validPayload())
            ->assertSessionHasErrors('account_selection');

        $this->assertSame(1, BankAccount::count());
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
            ->assertRedirect(route('bank-accounts.index'));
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
            ->assertRedirect(route('bank-accounts.index'));

        $this->assertDatabaseMissing('bank_accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('bank_accounts', ['id' => $otherAccount->id]);
    }

    public function test_sync_endpoint_imports_transactions_uncategorized_with_faked_woob()
    {
        $fake = new FakeWoobClient([
            ['id' => 'op1', 'date' => '2026-01-05', 'amount' => -42.50, 'label' => 'GROCERY STORE'],
        ]);
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)->post(route('bank-accounts.sync', $account->id));

        $response->assertRedirect(route('bank-accounts.index'));
        $response->assertSessionHas('status');
        $this->assertStringContainsString('1 imported', session('status'));

        $transaction = Transaction::sole();
        $this->assertSame($account->id, $transaction->bank_account_id);
        $this->assertSame('op1', $transaction->external_id);
        $this->assertSame('42.50', $transaction->amount);
        $this->assertNull($transaction->budget_id); // uncategorized until the user categorizes it
        $this->assertNotNull($account->fresh()->last_synced_at);
    }

    public function test_sync_is_owner_scoped_and_surfaces_woob_errors()
    {
        $otherAccount = BankAccount::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->actingAs($this->user)->post(route('bank-accounts.sync', $otherAccount->id))->assertNotFound();

        $fake = new FakeWoobClient;
        $fake->exception = new WoobException('woob exploded');
        $this->app->instance(WoobClient::class, $fake);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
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
