<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\McpToken;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_notifications_are_acknowledged_with_202_and_no_body()
    {
        $response = $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ], ['Authorization' => 'Bearer '.$this->readToken]);

        $response->assertStatus(202);
        $this->assertEmpty($response->getContent());
    }

    public function test_tools_list_returns_all_tools()
    {
        $response = $this->mcp('tools/list', [], $this->readToken);

        $response->assertOk();
        $names = collect($response->json('result.tools'))->pluck('name');

        foreach (['list_budgets', 'get_budget', 'list_transactions', 'list_reallocations',
            'create_budget', 'update_budget_month', 'create_transaction', 'delete_transaction',
            'create_reallocation', 'delete_budget'] as $tool) {
            $this->assertContains($tool, $names);
        }
    }

    public function test_missing_or_invalid_token_is_rejected()
    {
        $this->mcp('tools/list', [])->assertStatus(401);
        $this->mcp('tools/list', [], 'eagle_wrongtoken')->assertStatus(401);
    }

    public function test_unknown_method_returns_method_not_found()
    {
        $response = $this->mcp('resources/list', [], $this->readToken);

        $response->assertOk();
        $response->assertJsonPath('error.code', -32601);
    }

    public function test_malformed_body_returns_parse_error()
    {
        $response = $this->call('POST', '/mcp', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->readToken,
            'CONTENT_TYPE' => 'application/json',
        ], 'not json');

        $response->assertStatus(400);
        $this->assertSame(-32700, $response->json('error.code'));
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
        $this->assertSame(42.50, $tx['payload']['total']);
        $this->assertSame('Weekly shop', $tx['payload']['transactions'][0]['description']);

        $re = $this->callTool($this->readToken, 'list_reallocations');
        $this->assertFalse($re['isError']);
        $this->assertSame([], $re['payload']['reallocations']);
    }

    public function test_read_only_token_cannot_use_write_tools()
    {
        $result = $this->callTool($this->readToken, 'create_budget', [
            'name' => 'Nope',
            'start_month' => '2024-01',
            'start_amount' => 100,
        ]);

        $this->assertTrue($result['isError']);
        $this->assertDatabaseMissing('budgets', ['name' => 'Nope']);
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

        $updated = $this->callTool($this->fullToken, 'update_budget_month', [
            'budget_id' => $budgetId,
            'month' => '2024-03',
            'budgeted_amount' => 300,
            'realized_amount' => 120,
        ]);
        $this->assertFalse($updated['isError']);
        $this->assertSame(380.0, $updated['payload']['envelope']); // 200 + 300 - 120

        $this->assertDatabaseHas('budget_months', [
            'budget_id' => $budgetId,
            'budgeted_amount' => 300,
            'realized_amount' => 120,
        ]);
    }

    public function test_update_budget_month_enforces_contiguous_months()
    {
        $result = $this->callTool($this->fullToken, 'update_budget_month', [
            'budget_id' => $this->groceries->id,
            'month' => '2024-03',
            'budgeted_amount' => 100,
            'realized_amount' => 0,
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
        ]);
        $this->assertFalse($created['isError']);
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

        $list = $this->callTool($this->readToken, 'list_budgets');
        $this->assertNotContains('Secret', collect($list['payload']['budgets'])->pluck('name'));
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
