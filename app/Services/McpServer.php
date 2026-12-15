<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\McpToken;
use App\Models\Reallocation;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Built-in MCP (Model Context Protocol) server.
 *
 * Speaks stateless JSON-RPC 2.0 over a single POST /mcp endpoint (the
 * "Streamable HTTP" transport without server-initiated streams: every
 * request gets a plain application/json response, notifications get 202).
 *
 * The authenticated user and token scope are resolved by the
 * AuthenticateMcpToken middleware; every tool only ever touches the
 * budgets of that user. Write tools additionally require a full-control
 * token.
 */
class McpServer
{
    public const PROTOCOL_VERSION = '2025-06-18';

    /**
     * Tools that mutate data and therefore require a full-control token.
     */
    private const WRITE_TOOLS = [
        'create_budget',
        'update_budget_month',
        'create_transaction',
        'delete_transaction',
        'create_reallocation',
        'delete_budget',
    ];

    public function __construct(private BudgetCalculator $calculator) {}

    /**
     * Handle one JSON-RPC 2.0 request.
     *
     * Returns the response array, or null for notifications (no id), which
     * the controller answers with 202 Accepted and an empty body.
     */
    public function handle(array $payload, User $user, string $scope): ?array
    {
        $id = $payload['id'] ?? null;
        $method = $payload['method'] ?? null;

        if (! is_string($method)) {
            return $this->error($id, -32600, 'Invalid Request: "method" must be a string.');
        }

        // Notifications (no id) are acknowledged but never answered.
        if (str_starts_with($method, 'notifications/')) {
            return null;
        }

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities' => [
                    'tools' => ['listChanged' => false],
                ],
                'serverInfo' => [
                    'name' => 'eagle',
                    'version' => config('app.version', '1.0.0'),
                ],
                'instructions' => 'Personal budget tools for the authenticated Eagle user. '
                    .'Tokens with read-only permission can list budgets, months, transactions and reallocations; '
                    .'full-control tokens can also create and delete them.',
            ]),
            'ping' => $this->result($id, new \stdClass),
            'tools/list' => $this->result($id, ['tools' => $this->toolDefinitions()]),
            'tools/call' => $this->toolsCall($id, $payload['params'] ?? null, $user, $scope),
            default => $this->error($id, -32601, "Method not found: {$method}"),
        };
    }

    /**
     * Dispatch a tools/call request.
     */
    private function toolsCall(mixed $id, mixed $params, User $user, string $scope): array
    {
        if (! is_array($params) || ! isset($params['name']) || ! is_string($params['name'])) {
            return $this->error($id, -32602, 'Invalid params: tools/call requires a "name" string.');
        }

        $name = $params['name'];
        $arguments = $params['arguments'] ?? [];
        if (! is_array($arguments)) {
            return $this->error($id, -32602, 'Invalid params: "arguments" must be an object.');
        }

        if (! collect($this->toolDefinitions())->pluck('name')->contains($name)) {
            return $this->error($id, -32602, "Unknown tool: {$name}");
        }

        if (in_array($name, self::WRITE_TOOLS, true) && $scope !== McpToken::SCOPE_FULL) {
            return $this->result($id, $this->toolError(
                "Tool '{$name}' requires a full-control token; this token is read-only."
            ));
        }

        try {
            $data = $this->dispatch($name, $arguments, $user);
        } catch (McpToolException $e) {
            return $this->result($id, $this->toolError($e->getMessage()));
        }

        return $this->result($id, [
            'content' => [[
                'type' => 'text',
                // PRESERVE_ZERO_FRACTION keeps money values as floats (500.0, not 500).
                'text' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            ]],
        ]);
    }

    /**
     * Route a tool call to its handler.
     */
    private function dispatch(string $name, array $args, User $user): array
    {
        return match ($name) {
            'list_budgets' => $this->listBudgets($user),
            'get_budget' => $this->getBudget($user, $args),
            'list_transactions' => $this->listTransactions($user, $args),
            'list_reallocations' => $this->listReallocations($user, $args),
            'create_budget' => $this->createBudget($user, $args),
            'update_budget_month' => $this->updateBudgetMonth($user, $args),
            'create_transaction' => $this->createTransaction($user, $args),
            'delete_transaction' => $this->deleteTransaction($user, $args),
            'create_reallocation' => $this->createReallocation($user, $args),
            'delete_budget' => $this->deleteBudget($user, $args),
            default => throw new McpToolException("Unknown tool: {$name}"),
        };
    }

    // ------------------------------------------------------------------
    // Read tools (available to read-only and full-control tokens)
    // ------------------------------------------------------------------

    private function listBudgets(User $user): array
    {
        $now = Carbon::now()->startOfMonth();

        $budgets = Budget::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (Budget $budget) => [
                'id' => $budget->id,
                'name' => $budget->name,
                'start_month' => $budget->start_month->format('Y-m'),
                'start_amount' => (float) $budget->start_amount,
                'envelope' => $this->calculator->tailTotal($budget, $now),
                'net_borrowed' => $this->calculator->netBorrowed($budget),
            ])
            ->values()
            ->all();

        return ['budgets' => $budgets];
    }

    private function getBudget(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $now = Carbon::now()->startOfMonth();

        $months = $budget->months()->orderBy('month', 'asc')->get()
            ->map(fn ($m) => [
                'month' => $m->month->format('Y-m'),
                'budgeted_amount' => (float) $m->budgeted_amount,
                'realized_amount' => (float) $m->realized_amount,
                'envelope' => $this->calculator->envelopeAtMonth($budget, $m->month),
            ])
            ->values()
            ->all();

        $reallocation = fn (Reallocation $r) => [
            'id' => $r->id,
            'month' => $r->month->format('Y-m'),
            'amount' => (float) $r->amount,
            'recipient_budget_id' => $r->recipient_budget_id,
            'source_budget_id' => $r->source_budget_id,
        ];

        return [
            'id' => $budget->id,
            'name' => $budget->name,
            'start_month' => $budget->start_month->format('Y-m'),
            'start_amount' => (float) $budget->start_amount,
            'envelope' => $this->calculator->tailTotal($budget, $now),
            'net_borrowed' => $this->calculator->netBorrowed($budget),
            'negative_months' => $this->calculator->negativeMonths($budget)
                ->map(fn (Carbon $m) => $m->format('Y-m'))->values()->all(),
            'months' => $months,
            'reallocations_in' => $budget->reallocationsIn()->orderBy('month')->get()->map($reallocation)->values()->all(),
            'reallocations_out' => $budget->reallocationsOut()->orderBy('month')->get()->map($reallocation)->values()->all(),
        ];
    }

    private function listTransactions(User $user, array $args): array
    {
        $month = isset($args['month'])
            ? $this->requireMonth($args, 'month')
            : Carbon::now()->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $transactions = Transaction::whereHas('budget', fn ($q) => $q->where('user_id', $user->id))
            ->with('budget')
            ->whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (Transaction $t) => [
                'id' => $t->id,
                'budget_id' => $t->budget_id,
                'budget_name' => $t->budget->name,
                'date' => $t->date->format('Y-m-d'),
                'amount' => (float) $t->amount,
                'description' => $t->description,
            ])
            ->values()
            ->all();

        return [
            'month' => $month->format('Y-m'),
            'total' => array_sum(array_column($transactions, 'amount')),
            'transactions' => $transactions,
        ];
    }

    private function listReallocations(User $user, array $args): array
    {
        $query = Reallocation::query()
            ->whereHas('recipient', fn ($q) => $q->where('user_id', $user->id))
            ->orWhereHas('source', fn ($q) => $q->where('user_id', $user->id));

        if (isset($args['budget_id'])) {
            $budgetId = $this->requireId($args, 'budget_id');
            $query->where(fn ($q) => $q
                ->where('recipient_budget_id', $budgetId)
                ->orWhere('source_budget_id', $budgetId));
        }

        $reallocations = $query->orderBy('month', 'asc')
            ->get()
            ->map(fn (Reallocation $r) => [
                'id' => $r->id,
                'month' => $r->month->format('Y-m'),
                'amount' => (float) $r->amount,
                'recipient_budget_id' => $r->recipient_budget_id,
                'source_budget_id' => $r->source_budget_id,
            ])
            ->values()
            ->all();

        return ['reallocations' => $reallocations];
    }

    // ------------------------------------------------------------------
    // Write tools (full-control tokens only)
    // ------------------------------------------------------------------

    private function createBudget(User $user, array $args): array
    {
        $name = $this->requireString($args, 'name');
        $startMonth = $this->requireMonth($args, 'start_month');
        $startAmount = $this->requireAmount($args, 'start_amount', 0);

        $budget = Budget::create([
            'user_id' => $user->id,
            'name' => $name,
            'start_month' => $startMonth->format('Y-m-01'),
            'start_amount' => $startAmount,
        ]);

        return [
            'id' => $budget->id,
            'name' => $budget->name,
            'start_month' => $budget->start_month->format('Y-m'),
            'start_amount' => (float) $budget->start_amount,
        ];
    }

    private function updateBudgetMonth(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $month = $this->requireMonth($args, 'month');
        $budgeted = $this->requireAmount($args, 'budgeted_amount', 0);
        $realized = $this->requireAmount($args, 'realized_amount', 0);

        // Same contiguity rule as the web UI: when updating a month after
        // the start month, the previous month must already exist.
        if ($month->gt($budget->start_month)) {
            $prevExists = $budget->months()->where('month', $month->copy()->subMonth())->exists();
            if (! $prevExists) {
                throw new McpToolException(
                    'Previous month '.$month->copy()->subMonth()->format('Y-m').' must be created first.'
                );
            }
        }

        $budgetMonth = $budget->months()->firstOrCreate(['month' => $month]);
        $budgetMonth->update([
            'budgeted_amount' => $budgeted,
            'realized_amount' => $realized,
        ]);

        return [
            'budget_id' => $budget->id,
            'month' => $month->format('Y-m'),
            'budgeted_amount' => (float) $budgetMonth->budgeted_amount,
            'realized_amount' => (float) $budgetMonth->realized_amount,
            'envelope' => $this->calculator->envelopeAtMonth($budget, $month),
        ];
    }

    private function createTransaction(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $date = $this->requireDate($args, 'date');
        $amount = $this->requireAmount($args, 'amount', 0.01);
        $description = isset($args['description']) ? $this->requireString($args, 'description') : null;

        $transaction = Transaction::create([
            'budget_id' => $budget->id,
            'date' => $date->format('Y-m-d'),
            'amount' => $amount,
            'description' => $description,
        ]);

        return [
            'id' => $transaction->id,
            'budget_id' => $transaction->budget_id,
            'date' => $transaction->date->format('Y-m-d'),
            'amount' => (float) $transaction->amount,
            'description' => $transaction->description,
        ];
    }

    private function deleteTransaction(User $user, array $args): array
    {
        $id = $this->requireId($args, 'transaction_id');

        $transaction = Transaction::whereHas('budget', fn ($q) => $q->where('user_id', $user->id))
            ->find($id);
        if (! $transaction) {
            throw new McpToolException("Transaction {$id} not found.");
        }

        $transaction->delete();

        return ['deleted' => true, 'id' => $id];
    }

    private function createReallocation(User $user, array $args): array
    {
        $recipient = $this->ownBudget($user, $args, 'recipient_budget_id');
        $source = $this->ownBudget($user, $args, 'source_budget_id');
        $month = $this->requireMonth($args, 'month');
        $amount = $this->requireAmount($args, 'amount', 0.01);

        if ($source->id === $recipient->id) {
            throw new McpToolException('Cannot reallocate within the same budget.');
        }

        $monthDate = $month->format('Y-m-01');

        // One row per (recipient, source, month) — stacked rows are not allowed.
        $exists = Reallocation::where('recipient_budget_id', $recipient->id)
            ->where('source_budget_id', $source->id)
            ->where('month', $monthDate)
            ->exists();
        if ($exists) {
            throw new McpToolException('A reallocation from this source already exists for that month. Delete it first.');
        }

        try {
            $reallocation = Reallocation::create([
                'recipient_budget_id' => $recipient->id,
                'source_budget_id' => $source->id,
                'month' => $monthDate,
                'amount' => $amount,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new McpToolException('A reallocation from this source already exists for that month. Delete it first.');
        }

        return [
            'id' => $reallocation->id,
            'recipient_budget_id' => $reallocation->recipient_budget_id,
            'source_budget_id' => $reallocation->source_budget_id,
            'month' => $month->format('Y-m'),
            'amount' => (float) $reallocation->amount,
        ];
    }

    private function deleteBudget(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $id = $budget->id;

        $budget->months()->delete();
        // Reallocations and transactions cascade via their foreign keys.
        $budget->delete();

        return ['deleted' => true, 'id' => $id];
    }

    // ------------------------------------------------------------------
    // Argument validation helpers
    // ------------------------------------------------------------------

    /**
     * Fetch one of the user's own budgets or fail with a tool error.
     */
    private function ownBudget(User $user, array $args, string $key): Budget
    {
        $id = $this->requireId($args, $key);

        $budget = Budget::where('user_id', $user->id)->find($id);
        if (! $budget) {
            throw new McpToolException("Budget {$id} not found.");
        }

        return $budget;
    }

    private function requireId(array $args, string $key): int
    {
        $value = $args[$key] ?? null;
        if (! is_numeric($value) || (int) $value != $value) {
            throw new McpToolException("Argument '{$key}' must be an integer.");
        }

        return (int) $value;
    }

    private function requireString(array $args, string $key, int $max = 255): string
    {
        $value = $args[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new McpToolException("Argument '{$key}' must be a non-empty string.");
        }
        if (mb_strlen($value) > $max) {
            throw new McpToolException("Argument '{$key}' must be at most {$max} characters.");
        }

        return $value;
    }

    private function requireAmount(array $args, string $key, float $min): float
    {
        $value = $args[$key] ?? null;
        if (! is_numeric($value)) {
            throw new McpToolException("Argument '{$key}' must be a number.");
        }
        if ((float) $value < $min) {
            throw new McpToolException("Argument '{$key}' must be at least {$min}.");
        }

        return (float) $value;
    }

    /**
     * Parse a YYYY-MM month argument into the first day of that month.
     */
    private function requireMonth(array $args, string $key): Carbon
    {
        $value = $args[$key] ?? null;
        if (! is_string($value) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            throw new McpToolException("Argument '{$key}' must be a month in YYYY-MM format.");
        }

        // Parse with an explicit day: createFromFormat('Y-m', ...) would keep
        // today's day-of-month and overflow on short months (e.g. Feb 31).
        return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
    }

    private function requireDate(array $args, string $key): Carbon
    {
        $value = $args[$key] ?? null;
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new McpToolException("Argument '{$key}' must be a date in YYYY-MM-DD format.");
        }

        // createFromFormat silently rolls over impossible dates (e.g. Feb 31),
        // so validate the calendar date explicitly first.
        [$y, $m, $d] = array_map('intval', explode('-', $value));
        if (! checkdate($m, $d, $y)) {
            throw new McpToolException("Argument '{$key}' is not a valid calendar date.");
        }

        return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
    }

    // ------------------------------------------------------------------
    // JSON-RPC plumbing
    // ------------------------------------------------------------------

    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private function toolError(string $message): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $message]],
            'isError' => true,
        ];
    }

    // ------------------------------------------------------------------
    // Tool definitions exposed via tools/list
    // ------------------------------------------------------------------

    private function toolDefinitions(): array
    {
        $budgetId = ['type' => 'integer', 'description' => 'ID of one of your budgets'];

        return [
            [
                'name' => 'list_budgets',
                'description' => 'List all budgets of the authenticated user with their current envelope (cumulative balance) and net borrowed amount.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'required' => []],
            ],
            [
                'name' => 'get_budget',
                'description' => 'Get full details of one budget: monthly budgeted/realized amounts with the running envelope, months where the envelope dips below zero, and its reallocations.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['budget_id' => $budgetId],
                    'required' => ['budget_id'],
                ],
            ],
            [
                'name' => 'list_transactions',
                'description' => 'List the transactions of one month (YYYY-MM, defaults to the current month) across all your budgets, with the month total.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'description' => 'Month in YYYY-MM format (defaults to the current month)']],
                    'required' => [],
                ],
            ],
            [
                'name' => 'list_reallocations',
                'description' => 'List reallocations (borrowing between your budgets), optionally filtered to one budget.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['budget_id' => $budgetId],
                    'required' => [],
                ],
            ],
            [
                'name' => 'create_budget',
                'description' => 'Create a new budget. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Budget name'],
                        'start_month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'description' => 'Starting month in YYYY-MM format'],
                        'start_amount' => ['type' => 'number', 'minimum' => 0, 'description' => 'Initial envelope balance'],
                    ],
                    'required' => ['name', 'start_month', 'start_amount'],
                ],
            ],
            [
                'name' => 'update_budget_month',
                'description' => 'Set the budgeted and realized amounts of one month of a budget (creates the month record if needed). Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'budget_id' => $budgetId,
                        'month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'description' => 'Month in YYYY-MM format'],
                        'budgeted_amount' => ['type' => 'number', 'minimum' => 0],
                        'realized_amount' => ['type' => 'number', 'minimum' => 0],
                    ],
                    'required' => ['budget_id', 'month', 'budgeted_amount', 'realized_amount'],
                ],
            ],
            [
                'name' => 'create_transaction',
                'description' => 'Record a transaction (an expense categorized against one of your budgets). Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'budget_id' => $budgetId,
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Date in YYYY-MM-DD format'],
                        'amount' => ['type' => 'number', 'exclusiveMinimum' => 0],
                        'description' => ['type' => 'string', 'description' => 'Optional description'],
                    ],
                    'required' => ['budget_id', 'date', 'amount'],
                ],
            ],
            [
                'name' => 'delete_transaction',
                'description' => 'Delete a transaction. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['transaction_id' => ['type' => 'integer']],
                    'required' => ['transaction_id'],
                ],
            ],
            [
                'name' => 'create_reallocation',
                'description' => 'Move money from one of your budgets (source) to another (recipient) for a given month. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'recipient_budget_id' => $budgetId,
                        'source_budget_id' => $budgetId,
                        'month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'description' => 'Month in YYYY-MM format'],
                        'amount' => ['type' => 'number', 'exclusiveMinimum' => 0],
                    ],
                    'required' => ['recipient_budget_id', 'source_budget_id', 'month', 'amount'],
                ],
            ],
            [
                'name' => 'delete_budget',
                'description' => 'Delete a budget with its months, transactions and reallocations. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['budget_id' => $budgetId],
                    'required' => ['budget_id'],
                ],
            ],
        ];
    }
}
