<?php

namespace Tests\Feature;

use App\Jobs\SyncBankAccount;
use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\CategoryRule;
use App\Models\McpToken;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Verifies the built-in MCP server endpoint (POST /mcp): JSON-RPC handling,
 * bearer-token authentication, per-token permission enforcement (read-only
 * vs full control) and per-user data isolation.
 */
class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $readToken;

    private string $fullToken;

    private Budget $groceries;

    private Budget $rent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        [, $this->readToken] = McpToken::generate($this->user, 'reader', McpToken::SCOPE_READ);
        [, $this->fullToken] = McpToken::generate($this->user, 'writer', McpToken::SCOPE_FULL);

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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mcp(string $method, array $params = [], ?string $token = null, $id = 1)
    {
        $headers = [];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => $id,
            'method' => $method,
            'params' => $params,
        ], $headers);
    }

    private function rawMcp(string $body)
    {
        return $this->call('POST', '/mcp', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->readToken,
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    /**
     * Call a tool and return the decoded JSON payload of its text content.
     */
    private function callTool(string $token, string $name, array $arguments = []): array
    {
        $response = $this->mcp('tools/call', ['name' => $name, 'arguments' => $arguments], $token);
        $response->assertOk();
        $result = $response->json('result');

        $this->assertArrayHasKey('content', $result);

        return [
            'payload' => json_decode($result['content'][0]['text'], true),
            'text' => $result['content'][0]['text'],
            'isError' => (bool) ($result['isError'] ?? false),
        ];
    }

    public function test_initialize_returns_server_info_and_capabilities()
    {
        $response = $this->mcp('initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities' => new \stdClass,
            'clientInfo' => ['name' => 'test-agent', 'version' => '0.1'],
        ], $this->readToken);

        $response->assertOk();
        $response->assertJsonPath('jsonrpc', '2.0');
        $response->assertJsonPath('id', 1);
        $response->assertJsonPath('result.serverInfo.name', 'eagle');
        $response->assertJsonPath('result.capabilities.tools.listChanged', false);
        $this->assertNotNull($response->json('result.protocolVersion'));
    }

    public function test_ping_returns_empty_result()
    {
        $response = $this->mcp('ping', [], $this->readToken);

        $response->assertOk();
        $response->assertJsonPath('result', []);
    }

    public function test_requests_without_id_are_acknowledged_with_202_and_no_body()
    {
        foreach (['notifications/initialized', 'ping', 'tools/list', 'unknown/method'] as $method) {
            $response = $this->postJson('/mcp', [
                'jsonrpc' => '2.0',
                'method' => $method,
            ], ['Authorization' => 'Bearer '.$this->readToken]);

            $response->assertStatus(202);
            $this->assertEmpty($response->getContent());
        }
    }

    public function test_tools_list_returns_all_tools()
    {
        $response = $this->mcp('tools/list', [], $this->readToken);

        $response->assertOk();
        $names = collect($response->json('result.tools'))->pluck('name');

        foreach (['list_budgets', 'get_budget', 'list_transactions', 'list_planned_transactions', 'list_reallocations',
            'list_bank_accounts', 'list_category_rules', 'create_budget', 'update_budget_month',
            'create_transaction', 'create_planned_transaction', 'complete_planned_transaction',
            'update_transaction', 'delete_transaction', 'create_reallocation',
            'delete_budget', 'create_category_rule', 'update_category_rule', 'delete_category_rule',
            'apply_category_rules', 'sync_bank_account', 'rename_bank_account', 'delete_bank_account'] as $tool) {
            $this->assertContains($tool, $names);
        }
    }

    public function test_missing_or_invalid_token_is_rejected()
    {
        $this->mcp('tools/list', [])->assertStatus(401);
        $this->mcp('tools/list', [], 'eagle_wrongtoken')->assertStatus(401);
    }

    public function test_bearer_scheme_is_case_insensitive()
    {
        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'ping',
        ], ['Authorization' => 'bearer '.$this->readToken])->assertOk();
    }

    public function test_invalid_tokens_are_rate_limited_before_authentication()
    {
        for ($i = 0; $i < 60; $i++) {
            $this->mcp('tools/list', [], 'eagle_wrongtoken')->assertStatus(401);
        }

        $this->mcp('tools/list', [], 'eagle_wrongtoken')->assertStatus(429);
    }

    public function test_rotating_invalid_tokens_cannot_bypass_the_ip_rate_limit()
    {
        for ($i = 0; $i < 120; $i++) {
            $this->mcp('tools/list', [], 'eagle_wrongtoken_'.$i)->assertStatus(401);
        }

        $this->mcp('tools/list', [], 'eagle_wrongtoken_121')->assertStatus(429);
    }

    public function test_mcp_csrf_exemption_is_effective_when_csrf_middleware_is_enabled()
    {
        $middleware = new class($this->app, $this->app->make('encrypter')) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $this->app->instance(PreventRequestForgery::class, $middleware);

        $this->mcp('ping', [], $this->readToken)->assertOk();
        $this->post('/login', ['username' => 'nobody', 'password' => 'invalid'])
            ->assertStatus(419);
    }

    public function test_unknown_method_returns_method_not_found()
    {
        $response = $this->mcp('resources/list', [], $this->readToken);

        $response->assertOk();
        $response->assertJsonPath('error.code', -32601);
    }

    public function test_malformed_body_returns_parse_error()
    {
        $response = $this->rawMcp('not json');

        $response->assertStatus(400);
        $this->assertSame(-32700, $response->json('error.code'));
    }

    public function test_empty_object_and_scalar_body_return_invalid_request()
    {
        foreach (['{}', '"scalar"'] as $body) {
            $response = $this->rawMcp($body);

            $response->assertStatus(400);
            $this->assertSame(-32600, $response->json('error.code'));
            $this->assertStringNotContainsString('batch', $response->json('error.message'));
        }
    }

    public function test_json_rpc_id_must_be_a_string_number_or_null()
    {
        foreach ([true, [], new \stdClass] as $id) {
            $response = $this->postJson('/mcp', [
                'jsonrpc' => '2.0',
                'id' => $id,
                'method' => 'ping',
            ], ['Authorization' => 'Bearer '.$this->readToken]);

            $response->assertStatus(400);
            $response->assertJsonPath('error.code', -32600);
            $response->assertJsonPath('id', null);
        }

        $this->mcp('ping', [], $this->readToken, 'request-1')
            ->assertOk()
            ->assertJsonPath('id', 'request-1');
    }

    public function test_batch_and_invalid_params_are_rejected()
    {
        $batch = $this->rawMcp('[{"jsonrpc":"2.0","id":1,"method":"ping"}]');
        $batch->assertStatus(400)->assertJsonPath('error.code', -32600);

        $this->postJson('/mcp', [
            'id' => 1,
            'method' => 'ping',
        ], ['Authorization' => 'Bearer '.$this->readToken])
            ->assertStatus(400)
            ->assertJsonPath('error.code', -32600);

        $this->mcp('tools/call', ['name' => 'list_budgets', 'arguments' => 'invalid'], $this->readToken)
            ->assertOk()
            ->assertJsonPath('error.code', -32602);
    }

    public function test_read_only_token_can_list_budgets()
    {
        $result = $this->callTool($this->readToken, 'list_budgets');

        $this->assertFalse($result['isError']);
        $names = collect($result['payload']['budgets'])->pluck('name');
        $this->assertContains('Groceries', $names);
        $this->assertContains('Rent', $names);
    }

    public function test_read_only_token_can_get_budget_details()
    {
        $result = $this->callTool($this->readToken, 'get_budget', ['budget_id' => $this->groceries->id]);

        $this->assertFalse($result['isError']);
        $this->assertSame('Groceries', $result['payload']['name']);
        $this->assertSame(500.0, $result['payload']['start_amount']);
        $this->assertArrayHasKey('months', $result['payload']);
        $this->assertArrayHasKey('negative_months', $result['payload']);
    }

    public function test_budget_envelope_includes_future_months_like_the_web_index()
    {
        Carbon::setTestNow('2026-02-15');
        $this->groceries->months()->create([
            'month' => '2026-12-01',
            'budgeted_amount' => 250,
        ]);

        $list = $this->callTool($this->readToken, 'list_budgets');
        $listed = collect($list['payload']['budgets'])->firstWhere('id', $this->groceries->id);
        $this->assertSame(750.0, $listed['envelope']);

        $detail = $this->callTool($this->readToken, 'get_budget', ['budget_id' => $this->groceries->id]);
        $this->assertSame(750.0, $detail['payload']['envelope']);

        $response = $this->actingAs($this->user)->get(route('budgets.index'));
        $webBudget = $response->viewData('budgets')->firstWhere('id', $this->groceries->id);
        $this->assertSame(750.0, (float) $webBudget->total);
    }

    public function test_read_only_token_can_list_transactions_and_reallocations()
    {
        Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
            'description' => 'Weekly shop',
        ]);

        $tx = $this->callTool($this->readToken, 'list_transactions', ['month' => '2024-01']);
        $this->assertFalse($tx['isError']);
        $this->assertSame(-42.50, $tx['payload']['total']);
        $this->assertSame('Weekly shop', $tx['payload']['transactions'][0]['description']);
        $this->assertFalse($tx['payload']['transactions'][0]['is_credit']);
        $this->assertSame(-42.50, $tx['payload']['transactions'][0]['net_amount']);

        $re = $this->callTool($this->readToken, 'list_reallocations');
        $this->assertFalse($re['isError']);
        $this->assertSame([], $re['payload']['reallocations']);
    }

    public function test_mcp_hides_pending_planned_transactions_and_exposes_confirmed_plan_metadata()
    {
        $pending = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-20',
            'planned_date' => '2024-01-20',
            'amount' => 30,
            'description' => 'Pending plan',
            'status' => Transaction::STATUS_PENDING,
            'transaction_type' => Transaction::TYPE_DEBIT,
        ]);
        $confirmed = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-21',
            'planned_date' => '2024-01-20',
            'actual_date' => '2024-01-21',
            'amount' => 40,
            'description' => 'Confirmed plan',
            'status' => Transaction::STATUS_COMPLETED,
            'transaction_type' => Transaction::TYPE_REFUND,
            'is_credit' => true,
        ]);

        $result = $this->callTool($this->readToken, 'list_transactions', ['month' => '2024-01']);

        $this->assertFalse($result['isError']);
        $this->assertCount(1, $result['payload']['transactions']);
        $this->assertSame($confirmed->id, $result['payload']['transactions'][0]['id']);
        $this->assertSame(Transaction::STATUS_COMPLETED, $result['payload']['transactions'][0]['status']);
        $this->assertSame(Transaction::TYPE_REFUND, $result['payload']['transactions'][0]['transaction_type']);
        $this->assertSame('2024-01-20', $result['payload']['transactions'][0]['planned_date']);
        $this->assertSame('2024-01-21', $result['payload']['transactions'][0]['actual_date']);

        $update = $this->callTool($this->fullToken, 'update_transaction', [
            'transaction_id' => $pending->id,
            'amount' => 35,
        ]);
        $this->assertTrue($update['isError']);
        $this->assertSame(30.0, (float) $pending->fresh()->amount);
    }

    public function test_full_token_can_create_list_suggest_and_complete_planned_transactions()
    {
        Carbon::setTestNow('2026-12-23 12:00:00');

        $created = $this->callTool($this->fullToken, 'create_planned_transaction', [
            'budget_id' => $this->groceries->id,
            'planned_date' => '2026-12-20',
            'amount' => 30,
            'transaction_type' => Transaction::TYPE_DEBIT,
            'description' => 'MCP planned movement',
        ]);

        $this->assertFalse($created['isError'], $created['text']);
        $this->assertSame(Transaction::STATUS_PENDING, $created['payload']['status']);
        $this->assertSame('2026-12-20', $created['payload']['planned_date']);
        $this->assertTrue($created['payload']['overdue']);
        $this->assertSame([], $created['payload']['matching_transactions']);
        $plannedId = $created['payload']['id'];

        $manual = $this->callTool($this->fullToken, 'create_transaction', [
            'budget_id' => $this->groceries->id,
            'date' => '2026-12-21',
            'amount' => 30,
            'description' => 'MCP manual match',
            'is_credit' => false,
        ]);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $synced = Transaction::create([
            'budget_id' => $this->groceries->id,
            'bank_account_id' => $account->id,
            'external_id' => 'mcp-synced-match',
            'date' => '2026-12-22',
            'amount' => 30,
            'description' => 'MCP synced match',
            'is_credit' => false,
        ]);

        $list = $this->callTool($this->readToken, 'list_planned_transactions', [
            'status' => 'pending',
            'type' => 'debit',
            'budget_id' => $this->groceries->id,
        ]);

        $this->assertFalse($list['isError'], $list['text']);
        $this->assertSame(1, $list['payload']['total']);
        $this->assertSame($plannedId, $list['payload']['planned_transactions'][0]['id']);
        $this->assertCount(2, $list['payload']['planned_transactions'][0]['matching_transactions']);
        $this->assertEqualsCanonicalizing(
            [$manual['payload']['id'], $synced->id],
            array_column($list['payload']['planned_transactions'][0]['matching_transactions'], 'id')
        );

        $completed = $this->callTool($this->fullToken, 'complete_planned_transaction', [
            'transaction_id' => $plannedId,
            'matched_transaction_id' => $manual['payload']['id'],
        ]);

        $this->assertFalse($completed['isError'], $completed['text']);
        $this->assertSame(Transaction::STATUS_COMPLETED, $completed['payload']['status']);
        $this->assertSame($manual['payload']['id'], $completed['payload']['matched_transaction_id']);
        $this->assertSame($manual['payload']['id'], $completed['payload']['matched_transaction']['id']);
        $this->assertSame('2026-12-21', $completed['payload']['actual_date']);
        $this->assertSame([], $completed['payload']['matching_transactions']);

        $completedList = $this->callTool($this->readToken, 'list_planned_transactions', ['status' => 'completed']);
        $this->assertSame(1, $completedList['payload']['total']);
        $this->assertSame($manual['payload']['id'], $completedList['payload']['planned_transactions'][0]['matched_transaction']['id']);

        $actualTransactions = $this->callTool($this->readToken, 'list_transactions', ['month' => '2026-12']);
        $this->assertCount(2, $actualTransactions['payload']['transactions']);
        $this->assertNotContains($plannedId, array_column($actualTransactions['payload']['transactions'], 'id'));
        $this->assertSame(-60.0, $actualTransactions['payload']['total']);

        $duplicate = $this->callTool($this->fullToken, 'complete_planned_transaction', [
            'transaction_id' => $plannedId,
            'actual_date' => '2026-12-23',
        ]);
        $this->assertTrue($duplicate['isError']);
    }

    public function test_full_token_can_complete_a_planned_transaction_with_an_actual_date()
    {
        $created = $this->callTool($this->fullToken, 'create_planned_transaction', [
            'budget_id' => $this->groceries->id,
            'planned_date' => '2027-01-15',
            'amount' => 20,
            'transaction_type' => Transaction::TYPE_REFUND,
            'description' => 'MCP planned refund',
        ]);
        $plannedId = $created['payload']['id'];

        $completed = $this->callTool($this->fullToken, 'complete_planned_transaction', [
            'transaction_id' => $plannedId,
            'actual_date' => '2027-01-16',
        ]);

        $this->assertFalse($completed['isError'], $completed['text']);
        $this->assertSame(Transaction::STATUS_COMPLETED, $completed['payload']['status']);
        $this->assertSame(Transaction::TYPE_REFUND, $completed['payload']['transaction_type']);
        $this->assertTrue($completed['payload']['is_credit']);
        $this->assertSame('2027-01-16', $completed['payload']['actual_date']);
        $this->assertNull($completed['payload']['matched_transaction_id']);

        $transactions = $this->callTool($this->readToken, 'list_transactions', ['month' => '2027-01']);
        $this->assertCount(1, $transactions['payload']['transactions']);
        $this->assertSame($plannedId, $transactions['payload']['transactions'][0]['id']);
        $this->assertSame(20.0, $transactions['payload']['total']);
    }

    public function test_planned_transaction_mcp_validates_completion_and_ownership()
    {
        Carbon::setTestNow('2026-12-23 12:00:00');
        $created = $this->callTool($this->fullToken, 'create_planned_transaction', [
            'budget_id' => $this->groceries->id,
            'planned_date' => '2026-12-20',
            'amount' => 30,
            'transaction_type' => Transaction::TYPE_DEBIT,
        ]);
        $plannedId = $created['payload']['id'];

        $missing = $this->callTool($this->fullToken, 'complete_planned_transaction', ['transaction_id' => $plannedId]);
        $this->assertTrue($missing['isError']);
        $this->assertStringContainsString('exactly one', $missing['text']);

        $both = $this->callTool($this->fullToken, 'complete_planned_transaction', [
            'transaction_id' => $plannedId,
            'actual_date' => '2026-12-23',
            'matched_transaction_id' => 999,
        ]);
        $this->assertTrue($both['isError']);
        $this->assertStringContainsString('exactly one', $both['text']);

        $invalidMatch = $this->callTool($this->fullToken, 'complete_planned_transaction', [
            'transaction_id' => $plannedId,
            'matched_transaction_id' => 999,
        ]);
        $this->assertTrue($invalidMatch['isError']);
        $this->assertSame(Transaction::STATUS_PENDING, Transaction::find($plannedId)->status);

        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id]);
        $foreign = Transaction::create([
            'budget_id' => $otherBudget->id,
            'date' => '2026-12-20',
            'planned_date' => '2026-12-20',
            'amount' => 30,
            'status' => Transaction::STATUS_PENDING,
            'transaction_type' => Transaction::TYPE_DEBIT,
        ]);

        $list = $this->callTool($this->readToken, 'list_planned_transactions');
        $this->assertNotContains($foreign->id, array_column($list['payload']['planned_transactions'], 'id'));

        $foreignCompletion = $this->callTool($this->fullToken, 'complete_planned_transaction', [
            'transaction_id' => $foreign->id,
            'actual_date' => '2026-12-23',
        ]);
        $this->assertTrue($foreignCompletion['isError']);
        $this->assertSame(Transaction::STATUS_PENDING, $foreign->fresh()->status);
    }

    public function test_read_only_token_cannot_use_write_tools()
    {
        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-01',
            'amount' => 10,
        ]);

        $tools = [
            'create_budget' => ['name' => 'Nope', 'start_month' => '2024-01', 'start_amount' => 100],
            'update_budget_month' => ['budget_id' => $this->groceries->id, 'month' => '2024-01', 'budgeted_amount' => 100],
            'create_transaction' => ['budget_id' => $this->groceries->id, 'date' => '2024-01-02', 'amount' => 20],
            'delete_transaction' => ['transaction_id' => $transaction->id],
            'create_reallocation' => [
                'recipient_budget_id' => $this->groceries->id,
                'source_budget_id' => $this->rent->id,
                'month' => '2024-01',
                'amount' => 20,
            ],
            'delete_budget' => ['budget_id' => $this->rent->id],
        ];

        foreach ($tools as $tool => $arguments) {
            $result = $this->callTool($this->readToken, $tool, $arguments);
            $this->assertTrue($result['isError'], $tool);
        }

        $this->assertDatabaseMissing('budgets', ['name' => 'Nope']);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'amount' => 10]);
        $this->assertDatabaseHas('budgets', ['id' => $this->rent->id]);
        $this->assertSame(0, $this->groceries->months()->count());
        $this->assertSame(0, $this->groceries->reallocationsIn()->count());
    }

    public function test_full_token_can_create_budget_and_update_month()
    {
        $created = $this->callTool($this->fullToken, 'create_budget', [
            'name' => 'Vacation',
            'start_month' => '2024-03',
            'start_amount' => 200,
        ]);
        $this->assertFalse($created['isError']);
        $budgetId = $created['payload']['id'];

        Transaction::create([
            'budget_id' => $budgetId,
            'date' => '2024-03-15',
            'amount' => 120,
        ]);

        $updated = $this->callTool($this->fullToken, 'update_budget_month', [
            'budget_id' => $budgetId,
            'month' => '2024-03',
            'budgeted_amount' => 300,
        ]);
        $this->assertFalse($updated['isError']);
        $this->assertSame(120.0, $updated['payload']['realized_amount']);
        $this->assertSame(380.0, $updated['payload']['envelope']); // 200 + 300 - 120

        $this->assertDatabaseHas('budget_months', [
            'budget_id' => $budgetId,
            'budgeted_amount' => 300,
        ]);
    }

    public function test_update_budget_month_enforces_contiguous_months()
    {
        $result = $this->callTool($this->fullToken, 'update_budget_month', [
            'budget_id' => $this->groceries->id,
            'month' => '2024-03',
            'budgeted_amount' => 100,
        ]);

        $this->assertTrue($result['isError']);
        $this->assertDatabaseMissing('budget_months', ['budget_id' => $this->groceries->id]);
    }

    public function test_full_token_can_create_and_delete_transaction()
    {
        $created = $this->callTool($this->fullToken, 'create_transaction', [
            'budget_id' => $this->groceries->id,
            'date' => '2024-02-10',
            'amount' => 25.99,
            'description' => 'Market',
            'is_credit' => true,
        ]);
        $this->assertFalse($created['isError']);
        $this->assertTrue($created['payload']['is_credit']);
        $this->assertSame(25.99, $created['payload']['net_amount']);
        $id = $created['payload']['id'];

        $deleted = $this->callTool($this->fullToken, 'delete_transaction', ['transaction_id' => $id]);
        $this->assertFalse($deleted['isError']);
        $this->assertDatabaseMissing('transactions', ['id' => $id]);
    }

    public function test_full_token_can_create_reallocation()
    {
        $result = $this->callTool($this->fullToken, 'create_reallocation', [
            'recipient_budget_id' => $this->groceries->id,
            'source_budget_id' => $this->rent->id,
            'month' => '2024-02',
            'amount' => 100,
        ]);

        $this->assertFalse($result['isError']);
        $this->assertDatabaseHas('reallocations', [
            'recipient_budget_id' => $this->groceries->id,
            'source_budget_id' => $this->rent->id,
            'amount' => 100,
        ]);
    }

    public function test_create_reallocation_rejects_duplicate_and_self()
    {
        $args = [
            'recipient_budget_id' => $this->groceries->id,
            'source_budget_id' => $this->rent->id,
            'month' => '2024-02',
            'amount' => 100,
        ];
        $this->assertFalse($this->callTool($this->fullToken, 'create_reallocation', $args)['isError']);

        $duplicate = $this->callTool($this->fullToken, 'create_reallocation', $args);
        $this->assertTrue($duplicate['isError']);

        $self = $this->callTool($this->fullToken, 'create_reallocation', [
            'recipient_budget_id' => $this->groceries->id,
            'source_budget_id' => $this->groceries->id,
            'month' => '2024-03',
            'amount' => 10,
        ]);
        $this->assertTrue($self['isError']);
    }

    public function test_full_token_can_delete_budget()
    {
        $result = $this->callTool($this->fullToken, 'delete_budget', ['budget_id' => $this->rent->id]);

        $this->assertFalse($result['isError']);
        $this->assertDatabaseMissing('budgets', ['id' => $this->rent->id]);
    }

    public function test_invalid_arguments_return_tool_error_not_server_error()
    {
        $result = $this->callTool($this->fullToken, 'create_budget', [
            'name' => '',
            'start_month' => '2024-13',
        ]);

        $this->assertTrue($result['isError']);
    }

    public function test_amounts_beyond_the_database_limit_return_tool_error()
    {
        $result = $this->callTool($this->fullToken, 'create_budget', [
            'name' => 'Huge',
            'start_month' => '2024-01',
            'start_amount' => 1e300,
        ]);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('at most 9999999999999.99', $result['text']);
        $this->assertDatabaseMissing('budgets', ['name' => 'Huge']);
    }

    public function test_unknown_tool_returns_invalid_params_error()
    {
        $response = $this->mcp('tools/call', ['name' => 'nope', 'arguments' => []], $this->fullToken);

        $response->assertOk();
        $response->assertJsonPath('error.code', -32602);
    }

    public function test_token_cannot_access_another_users_budget()
    {
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create([
            'user_id' => $other->id,
            'name' => 'Secret',
            'start_month' => '2024-01-01',
            'start_amount' => 10,
        ]);

        $result = $this->callTool($this->readToken, 'get_budget', ['budget_id' => $otherBudget->id]);
        $this->assertTrue($result['isError']);

        $reallocations = $this->callTool($this->readToken, 'list_reallocations', ['budget_id' => $otherBudget->id]);
        $this->assertTrue($reallocations['isError']);

        $list = $this->callTool($this->readToken, 'list_budgets');
        $this->assertNotContains('Secret', collect($list['payload']['budgets'])->pluck('name'));
    }

    public function test_budget_details_compute_realized_from_debits_and_credits()
    {
        $this->groceries->months()->create([
            'month' => '2024-01-01',
            'budgeted_amount' => 300,
        ]);
        Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-10',
            'amount' => 120,
        ]);
        Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-11',
            'amount' => 20,
            'is_credit' => true,
        ]);

        $result = $this->callTool($this->readToken, 'get_budget', ['budget_id' => $this->groceries->id]);

        $this->assertFalse($result['isError']);
        $this->assertSame(100.0, $result['payload']['months'][0]['realized_amount']);
        $this->assertSame(700.0, $result['payload']['months'][0]['envelope']);
    }

    public function test_list_transactions_supports_filters_and_synced_uncategorized_rows()
    {
        $account = BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Checking',
        ]);
        $categorized = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-15',
            'amount' => 42.50,
            'description' => 'Weekly shop',
        ]);
        $synced = Transaction::create([
            'bank_account_id' => $account->id,
            'external_id' => 'op1',
            'date' => '2024-01-20',
            'amount' => 15,
            'description' => 'Refund',
            'is_credit' => true,
        ]);

        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id]);
        $otherAccount = BankAccount::factory()->create(['user_id' => $other->id]);
        Transaction::create([
            'bank_account_id' => $otherAccount->id,
            'external_id' => 'secret',
            'date' => '2024-01-21',
            'amount' => 999,
        ]);

        $all = $this->callTool($this->readToken, 'list_transactions', ['month' => '2024-01']);
        $this->assertFalse($all['isError']);
        $this->assertCount(2, $all['payload']['transactions']);
        $this->assertSame(-27.50, $all['payload']['total']);

        $budget = $this->callTool($this->readToken, 'list_transactions', [
            'month' => '2024-01',
            'budget_id' => $this->groceries->id,
        ]);
        $this->assertCount(1, $budget['payload']['transactions']);
        $this->assertSame($categorized->id, $budget['payload']['transactions'][0]['id']);

        $uncategorized = $this->callTool($this->readToken, 'list_transactions', [
            'month' => '2024-01',
            'uncategorized' => true,
        ]);
        $this->assertCount(1, $uncategorized['payload']['transactions']);
        $this->assertSame($synced->id, $uncategorized['payload']['transactions'][0]['id']);
        $this->assertNull($uncategorized['payload']['transactions'][0]['budget_name']);
        $this->assertSame('Checking', $uncategorized['payload']['transactions'][0]['bank_account_name']);
        $this->assertTrue($uncategorized['payload']['transactions'][0]['synced']);
        $this->assertSame(15.0, $uncategorized['payload']['total']);

        $foreign = $this->callTool($this->readToken, 'list_transactions', [
            'month' => '2024-01',
            'budget_id' => $otherBudget->id,
        ]);
        $this->assertTrue($foreign['isError']);
    }

    public function test_full_token_can_update_categorize_and_uncategorize_transaction()
    {
        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-02-10',
            'amount' => 10,
            'description' => 'Old',
        ]);

        $updated = $this->callTool($this->fullToken, 'update_transaction', [
            'transaction_id' => $transaction->id,
            'budget_id' => $this->rent->id,
            'amount' => 25,
            'description' => null,
            'is_credit' => true,
        ]);

        $this->assertFalse($updated['isError']);
        $this->assertSame($this->rent->id, $updated['payload']['budget_id']);
        $this->assertSame(25.0, $updated['payload']['amount']);
        $this->assertNull($updated['payload']['description']);
        $this->assertTrue($updated['payload']['is_credit']);
        $this->assertSame('2024-02-10', $updated['payload']['date']);

        $uncategorized = $this->callTool($this->fullToken, 'update_transaction', [
            'transaction_id' => $transaction->id,
            'budget_id' => null,
        ]);
        $this->assertFalse($uncategorized['isError']);
        $this->assertNull($uncategorized['payload']['budget_id']);

        $empty = $this->callTool($this->fullToken, 'update_transaction', [
            'transaction_id' => $transaction->id,
        ]);
        $this->assertTrue($empty['isError']);
    }

    public function test_read_only_token_can_list_bank_accounts_without_credentials()
    {
        BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Checking',
            'credentials' => ['login' => 'jane', 'password' => 's3cret'],
            'sync_status' => 'done',
            'sync_result' => 'imported 2',
            'sync_since' => '2024-01-01',
        ]);
        BankAccount::factory()->create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Secret account',
        ]);

        $result = $this->callTool($this->readToken, 'list_bank_accounts');

        $this->assertFalse($result['isError']);
        $this->assertCount(1, $result['payload']['bank_accounts']);
        $this->assertSame('Checking', $result['payload']['bank_accounts'][0]['name']);
        $this->assertSame('done', $result['payload']['bank_accounts'][0]['sync_status']);
        $this->assertSame('2024-01-01', $result['payload']['bank_accounts'][0]['sync_since']);
        $this->assertArrayNotHasKey('credentials', $result['payload']['bank_accounts'][0]);
        $this->assertStringNotContainsString('s3cret', json_encode($result['payload']));
    }

    public function test_full_token_can_rename_sync_and_delete_bank_account()
    {
        Queue::fake();
        $account = BankAccount::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Old name',
        ]);
        $transaction = Transaction::create([
            'bank_account_id' => $account->id,
            'external_id' => 'op1',
            'date' => '2024-01-05',
            'amount' => 10,
        ]);

        $renamed = $this->callTool($this->fullToken, 'rename_bank_account', [
            'bank_account_id' => $account->id,
            'name' => 'New name',
        ]);
        $this->assertFalse($renamed['isError']);
        $this->assertSame('New name', $renamed['payload']['name']);

        $sync = $this->callTool($this->fullToken, 'sync_bank_account', [
            'bank_account_id' => $account->id,
        ]);
        $this->assertFalse($sync['isError']);
        $this->assertTrue($sync['payload']['queued']);
        $this->assertSame('queued', $sync['payload']['bank_account']['sync_status']);
        $this->assertNotNull($account->fresh()->sync_claimed_at);
        Queue::assertPushed(SyncBankAccount::class, fn (SyncBankAccount $job) => $job->accountId === $account->id);

        $duplicate = $this->callTool($this->fullToken, 'sync_bank_account', [
            'bank_account_id' => $account->id,
        ]);
        $this->assertTrue($duplicate['isError']);

        $deleted = $this->callTool($this->fullToken, 'delete_bank_account', [
            'bank_account_id' => $account->id,
        ]);
        $this->assertFalse($deleted['isError']);
        $this->assertDatabaseMissing('bank_accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'bank_account_id' => null,
        ]);
    }

    public function test_bank_account_tools_are_owner_scoped()
    {
        Queue::fake();
        $otherAccount = BankAccount::factory()->create([
            'user_id' => User::factory()->create()->id,
        ]);

        foreach (['sync_bank_account', 'rename_bank_account', 'delete_bank_account'] as $tool) {
            $arguments = ['bank_account_id' => $otherAccount->id];
            if ($tool === 'rename_bank_account') {
                $arguments['name'] = 'Hijacked';
            }

            $result = $this->callTool($this->fullToken, $tool, $arguments);
            $this->assertTrue($result['isError'], $tool);
        }

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('bank_accounts', ['id' => $otherAccount->id]);
    }

    public function test_category_rule_crud_list_and_retro_apply()
    {
        $created = $this->callTool($this->fullToken, 'create_category_rule', [
            'pattern' => ' Super U ',
            'budget_id' => $this->groceries->id,
        ]);
        $this->assertFalse($created['isError']);
        $this->assertSame('super u', $created['payload']['pattern']);
        $ruleId = $created['payload']['id'];

        $list = $this->callTool($this->readToken, 'list_category_rules');
        $this->assertCount(1, $list['payload']['category_rules']);
        $this->assertSame('Groceries', $list['payload']['category_rules'][0]['budget_name']);

        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);
        $matching = Transaction::create([
            'bank_account_id' => $account->id,
            'external_id' => 'op1',
            'date' => '2024-01-05',
            'amount' => 12.34,
            'description' => 'SUPER U PARIS',
        ]);
        $unmatched = Transaction::create([
            'bank_account_id' => $account->id,
            'external_id' => 'op2',
            'date' => '2024-01-06',
            'amount' => 56.78,
            'description' => 'BOULANGERIE',
        ]);
        $alreadyCategorized = Transaction::create([
            'bank_account_id' => $account->id,
            'external_id' => 'op3',
            'budget_id' => $this->rent->id,
            'date' => '2024-01-07',
            'amount' => 10,
            'description' => 'Super U',
        ]);

        $applied = $this->callTool($this->fullToken, 'apply_category_rules');
        $this->assertFalse($applied['isError']);
        $this->assertSame(1, $applied['payload']['categorized']);
        $this->assertSame($this->groceries->id, $matching->fresh()->budget_id);
        $this->assertNull($unmatched->fresh()->budget_id);
        $this->assertSame($this->rent->id, $alreadyCategorized->fresh()->budget_id);

        $updated = $this->callTool($this->fullToken, 'update_category_rule', [
            'category_rule_id' => $ruleId,
            'pattern' => 'Carrefour',
            'budget_id' => $this->rent->id,
        ]);
        $this->assertFalse($updated['isError']);
        $this->assertSame('carrefour', $updated['payload']['pattern']);
        $this->assertSame($this->rent->id, $updated['payload']['budget_id']);

        $deleted = $this->callTool($this->fullToken, 'delete_category_rule', [
            'category_rule_id' => $ruleId,
        ]);
        $this->assertFalse($deleted['isError']);
        $this->assertDatabaseMissing('category_rules', ['id' => $ruleId]);
        $this->assertSame($this->groceries->id, $matching->fresh()->budget_id);
    }

    public function test_category_rule_validation_and_ownership()
    {
        $other = User::factory()->create();
        $otherBudget = Budget::factory()->create(['user_id' => $other->id]);

        $foreignBudget = $this->callTool($this->fullToken, 'create_category_rule', [
            'pattern' => 'secret',
            'budget_id' => $otherBudget->id,
        ]);
        $this->assertTrue($foreignBudget['isError']);

        $blank = $this->callTool($this->fullToken, 'create_category_rule', [
            'pattern' => '   ',
            'budget_id' => $this->groceries->id,
        ]);
        $this->assertTrue($blank['isError']);

        $created = $this->callTool($this->fullToken, 'create_category_rule', [
            'pattern' => 'super u',
            'budget_id' => $this->groceries->id,
        ]);
        $ruleId = $created['payload']['id'];

        $duplicate = $this->callTool($this->fullToken, 'create_category_rule', [
            'pattern' => 'SUPER U',
            'budget_id' => $this->rent->id,
        ]);
        $this->assertTrue($duplicate['isError']);

        $sameRule = $this->callTool($this->fullToken, 'update_category_rule', [
            'category_rule_id' => $ruleId,
            'pattern' => 'SUPER U ',
            'budget_id' => $this->groceries->id,
        ]);
        $this->assertFalse($sameRule['isError']);

        $otherRule = CategoryRule::create([
            'user_id' => $other->id,
            'budget_id' => $otherBudget->id,
            'pattern' => 'other rule',
        ]);
        $foreignUpdate = $this->callTool($this->fullToken, 'update_category_rule', [
            'category_rule_id' => $otherRule->id,
            'pattern' => 'hijacked',
            'budget_id' => $this->groceries->id,
        ]);
        $this->assertTrue($foreignUpdate['isError']);

        $foreignDelete = $this->callTool($this->fullToken, 'delete_category_rule', [
            'category_rule_id' => $otherRule->id,
        ]);
        $this->assertTrue($foreignDelete['isError']);

        $list = $this->callTool($this->readToken, 'list_category_rules');
        $this->assertCount(1, $list['payload']['category_rules']);
        $this->assertSame($ruleId, $list['payload']['category_rules'][0]['id']);
    }

    public function test_read_only_token_cannot_use_new_write_tools()
    {
        Queue::fake();
        $transaction = Transaction::create([
            'budget_id' => $this->groceries->id,
            'date' => '2024-01-01',
            'amount' => 10,
        ]);
        $rule = CategoryRule::create([
            'user_id' => $this->user->id,
            'budget_id' => $this->groceries->id,
            'pattern' => 'super u',
        ]);
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        $tools = [
            'update_transaction' => ['transaction_id' => $transaction->id, 'amount' => 99],
            'create_planned_transaction' => [
                'budget_id' => $this->groceries->id,
                'planned_date' => '2024-01-02',
                'amount' => 20,
                'transaction_type' => Transaction::TYPE_DEBIT,
            ],
            'complete_planned_transaction' => ['transaction_id' => $transaction->id, 'actual_date' => '2024-01-02'],
            'create_category_rule' => ['pattern' => 'new rule', 'budget_id' => $this->rent->id],
            'update_category_rule' => ['category_rule_id' => $rule->id, 'pattern' => 'updated', 'budget_id' => $this->rent->id],
            'delete_category_rule' => ['category_rule_id' => $rule->id],
            'apply_category_rules' => [],
            'sync_bank_account' => ['bank_account_id' => $account->id],
            'rename_bank_account' => ['bank_account_id' => $account->id, 'name' => 'Changed'],
            'delete_bank_account' => ['bank_account_id' => $account->id],
        ];

        foreach ($tools as $tool => $arguments) {
            $result = $this->callTool($this->readToken, $tool, $arguments);
            $this->assertTrue($result['isError'], $tool);
        }

        Queue::assertNothingPushed();
        $this->assertSame(10.0, (float) $transaction->fresh()->amount);
        $this->assertSame('super u', $rule->fresh()->pattern);
        $this->assertDatabaseHas('bank_accounts', ['id' => $account->id]);
    }

    public function test_bank_sync_tools_are_rate_limited()
    {
        Queue::fake();
        $account = BankAccount::factory()->create(['user_id' => $this->user->id]);

        for ($i = 0; $i < 10; $i++) {
            $account->refresh()->update(['sync_status' => null]);
            $this->assertNull($account->fresh()->sync_status);
            $result = $this->callTool($this->fullToken, 'sync_bank_account', [
                'bank_account_id' => $account->id,
            ]);
            $this->assertFalse($result['isError'], $result['text']);
        }

        $account->refresh()->update(['sync_status' => null]);
        $limited = $this->callTool($this->fullToken, 'sync_bank_account', [
            'bank_account_id' => $account->id,
        ]);

        $this->assertTrue($limited['isError']);
        Queue::assertPushed(SyncBankAccount::class, 10);
    }

    public function test_revoked_token_stops_working()
    {
        $this->mcp('tools/list', [], $this->readToken)->assertOk();

        McpToken::where('user_id', $this->user->id)->where('scope', McpToken::SCOPE_READ)->delete();

        $this->mcp('tools/list', [], $this->readToken)->assertStatus(401);
    }

    public function test_token_last_used_at_is_updated()
    {
        $this->assertNull(McpToken::first()->last_used_at);

        $this->mcp('ping', [], $this->readToken)->assertOk();

        $this->assertNotNull(McpToken::where('scope', McpToken::SCOPE_READ)->first()->last_used_at);
    }
}
