<?php

namespace App\Http\Controllers;

use App\Models\McpToken;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class McpTokenController extends Controller
{
    /**
     * Create a new MCP token for the authenticated user.
     *
     * The plain-text token is flashed to the session so the profile page can
     * show it exactly once.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'scope' => ['required', Rule::in([McpToken::SCOPE_READ, McpToken::SCOPE_FULL])],
        ]);

        [$token, $plain] = McpToken::generate($request->user(), $data['name'], $data['scope']);

        return redirect()->route('profile')
            ->with('status', "MCP token '{$token->name}' created. Copy it now, it will not be shown again.")
            ->with('new_mcp_token', $plain);
    }

    /**
     * Change the permission (scope) of an existing token.
     */
    public function update(Request $request, $id)
    {
        $token = McpToken::where('user_id', $request->user()->id)->findOrFail($id);

        $data = $request->validate([
            'scope' => ['required', Rule::in([McpToken::SCOPE_READ, McpToken::SCOPE_FULL])],
        ]);

        $token->update(['scope' => $data['scope']]);

        return redirect()->route('profile')
            ->with('status', "Permission of token '{$token->name}' updated to '{$token->scope}'.");
    }

    /**
     * Revoke (delete) a token. The token immediately stops working.
     */
    public function destroy(Request $request, $id)
    {
        $token = McpToken::where('user_id', $request->user()->id)->findOrFail($id);
        $name = $token->name;
        $token->delete();

        return redirect()->route('profile')->with('status', "MCP token '{$name}' revoked.");
    }
}
