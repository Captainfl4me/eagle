<?php

namespace Tests\Feature;

use App\Models\McpToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies MCP token management from the profile page: creating a token
 * (plain token shown once), editing its permission (read-only vs
 * full control), revoking it, and ownership scoping.
 */
class McpTokenTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_profile_lists_mcp_tokens()
    {
        McpToken::generate($this->user, 'My agent', McpToken::SCOPE_READ);

        $response = $this->actingAs($this->user)->get(route('profile'));

        $response->assertOk();
        $response->assertSee('MCP access');
        $response->assertSee('My agent');
        $response->assertSee('Read-only');
    }

    public function test_user_can_create_token_and_plain_token_is_shown_once()
    {
        $response = $this->actingAs($this->user)->post(route('mcp.tokens.store'), [
            'name' => 'Claude',
            'scope' => 'full',
        ]);

        $response->assertRedirect(route('profile'));
        $response->assertSessionHas('new_mcp_token');

        $plain = session('new_mcp_token');
        $this->assertStringStartsWith('eagle_', $plain);

        // Only the hash is stored, never the plain token.
        $token = McpToken::where('user_id', $this->user->id)->sole();
        $this->assertSame('full', $token->scope);
        $this->assertSame(hash('sha256', $plain), $token->token_hash);

        // The plain token is displayed on the first profile load after
        // creation (flash data) but never again afterwards. Checked before
        // any other request, which would age the flash data out.
        $this->actingAs($this->user)->get(route('profile'))->assertSee($plain);
        $this->actingAs($this->user)->get(route('profile'))->assertDontSee($plain);

        // The plain token actually authenticates against the MCP endpoint.
        $mcp = $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], ['Authorization' => 'Bearer '.$plain]);
        $mcp->assertOk();
    }

    public function test_token_hash_is_hidden_from_serialization()
    {
        [$token] = McpToken::generate($this->user, 'Agent', McpToken::SCOPE_READ);

        $this->assertArrayNotHasKey('token_hash', $token->toArray());
        $this->assertStringNotContainsString($token->token_hash, $token->toJson());
    }

    public function test_create_token_validates_input()
    {
        $this->actingAs($this->user)->post(route('mcp.tokens.store'), [
            'name' => '',
            'scope' => 'admin',
        ])->assertSessionHasErrors(['name', 'scope']);

        $this->assertSame(0, McpToken::count());
    }

    public function test_user_can_edit_token_permission()
    {
        [$token, $plain] = McpToken::generate($this->user, 'Agent', McpToken::SCOPE_READ);

        // Read-only token cannot write.
        $denied = $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'create_budget', 'arguments' => [
                'name' => 'X', 'start_month' => '2024-01', 'start_amount' => 1,
            ]],
        ], ['Authorization' => 'Bearer '.$plain]);
        $this->assertTrue($denied->json('result.isError'));

        // Promote to full control.
        $this->actingAs($this->user)->patch(route('mcp.tokens.update', $token->id), [
            'scope' => 'full',
        ])->assertRedirect(route('profile'));

        $this->assertSame('full', $token->fresh()->scope);

        // Same token can now write.
        $allowed = $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'create_budget', 'arguments' => [
                'name' => 'X', 'start_month' => '2024-01', 'start_amount' => 1,
            ]],
        ], ['Authorization' => 'Bearer '.$plain]);
        $this->assertFalse((bool) $allowed->json('result.isError'));

        // And can be demoted back to read-only.
        $this->actingAs($this->user)->patch(route('mcp.tokens.update', $token->id), [
            'scope' => 'read',
        ])->assertRedirect(route('profile'));
        $this->assertSame('read', $token->fresh()->scope);
    }

    public function test_user_can_revoke_token()
    {
        [$token, $plain] = McpToken::generate($this->user, 'Agent', McpToken::SCOPE_READ);

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ], ['Authorization' => 'Bearer '.$plain])->assertOk();

        $this->actingAs($this->user)->delete(route('mcp.tokens.destroy', $token->id))
            ->assertRedirect(route('profile'));

        $this->assertDatabaseMissing('mcp_tokens', ['id' => $token->id]);

        $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping',
        ], ['Authorization' => 'Bearer '.$plain])->assertStatus(401);
    }

    public function test_user_cannot_manage_other_users_tokens()
    {
        $other = User::factory()->create();
        [$token] = McpToken::generate($other, 'Not mine', McpToken::SCOPE_READ);

        $this->actingAs($this->user)->patch(route('mcp.tokens.update', $token->id), ['scope' => 'full'])
            ->assertNotFound();
        $this->actingAs($this->user)->delete(route('mcp.tokens.destroy', $token->id))
            ->assertNotFound();

        $this->assertSame('read', $token->fresh()->scope);
        $this->assertDatabaseHas('mcp_tokens', ['id' => $token->id]);
    }

    public function test_mcp_routes_require_login()
    {
        $this->post(route('mcp.tokens.store'), ['name' => 'x', 'scope' => 'read'])
            ->assertRedirect(route('login'));
    }
}
