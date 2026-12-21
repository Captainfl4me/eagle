<?php

namespace App\Http\Controllers;

use App\Services\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Single endpoint of the built-in MCP server: POST /mcp.
 *
 * Accepts one JSON-RPC 2.0 message per request (stateless Streamable HTTP
 * transport). Authentication is done by the mcp.token middleware via a
 * per-user bearer token.
 */
class McpController extends Controller
{
    public function handle(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->jsonRpcError(null, -32700, 'Parse error: body must be valid JSON.', 400);
        }

        if (! is_array($payload) || $payload === []) {
            return $this->jsonRpcError(null, -32600, 'Invalid Request: expected a JSON-RPC 2.0 object.', 400);
        }

        if (array_is_list($payload)) {
            return $this->jsonRpcError(null, -32600, 'Invalid Request: batch requests are not supported.', 400);
        }

        if (array_key_exists('id', $payload) && ! $this->validId($payload['id'])) {
            return $this->jsonRpcError(null, -32600, 'Invalid Request: "id" must be a string, number, or null.', 400);
        }

        if (($payload['jsonrpc'] ?? null) !== '2.0') {
            return $this->jsonRpcError($payload['id'] ?? null, -32600, 'Invalid Request: "jsonrpc" must be "2.0".', 400);
        }

        /** @var McpServer $server */
        $server = app(McpServer::class);

        $response = $server->handle(
            $payload,
            $request->attributes->get('mcp_user'),
            $request->attributes->get('mcp_token')->scope,
        );

        // Notifications are acknowledged with 202 and no body.
        if ($response === null) {
            return response('', 202);
        }

        return response()->json($response);
    }

    private function validId(mixed $id): bool
    {
        return $id === null || is_string($id) || is_int($id) || (is_float($id) && is_finite($id));
    }

    private function jsonRpcError(mixed $id, int $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }
}
