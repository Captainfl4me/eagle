<?php

namespace App\Http\Middleware;

use App\Models\McpToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates MCP requests via a per-user bearer token
 * (Authorization: Bearer eagle_...). The resolved token and user are
 * attached to the request attributes as "mcp_token" and "mcp_user".
 */
class AuthenticateMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('Authorization', '');

        if (! str_starts_with($header, 'Bearer ')) {
            return $this->deny('Missing bearer token. Send "Authorization: Bearer <token>".');
        }

        $plain = trim(substr($header, strlen('Bearer ')));
        if ($plain === '') {
            return $this->deny('Missing bearer token. Send "Authorization: Bearer <token>".');
        }

        $token = McpToken::findByPlainToken($plain);
        if (! $token) {
            return $this->deny('Invalid or revoked token.');
        }

        $token->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('mcp_token', $token);
        $request->attributes->set('mcp_user', $token->user);

        return $next($request);
    }

    private function deny(string $message): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32001, 'message' => $message],
        ], 401);
    }
}
