<?php

namespace App\Services;

use RuntimeException;

/**
 * A user-facing tool failure (invalid arguments, unknown resource, ...).
 * Surfaced to the MCP client as a tool result with isError=true.
 */
class McpToolException extends RuntimeException
{
    //
}
