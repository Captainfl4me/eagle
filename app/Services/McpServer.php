<?php

namespace App\Services;

use App\Jobs\SyncBankAccount;
use App\Models\BankAccount;
use App\Models\Budget;
use App\Models\CategoryRule;
use App\Models\McpToken;
use App\Models\Reallocation;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/**
 * Built-in MCP (Model Context Protocol) server.
 *
 * Speaks stateless JSON-RPC 2.0 over a single POST /mcp endpoint (the
 * "Streamable HTTP" transport without server-initiated streams: every
 * request gets a plain application/json response, notifications get 202).
 *
 * The authenticated user and token scope are resolved by the
 * AuthenticateMcpToken middleware; every tool only ever touches data owned
 * by that user. Write tools additionally require a full-control token.
 */
class McpServer
{
    public const PROTOCOL_VERSION = '2025-06-18';

    private const MAX_AMOUNT = 9999999999999.99;

    /**
     * Tools that mutate data and therefore require a full-control token.
     */
    private const WRITE_TOOLS = [
        'create_budget',
        'update_budget_month',
        'create_transaction',
        'create_planned_transaction',
        'complete_planned_transaction',
        'update_transaction',
        'delete_transaction',
        'create_reallocation',
        'delete_budget',
        'create_category_rule',
        'update_category_rule',
        'delete_category_rule',
        'apply_category_rules',
        'sync_bank_account',
        'rename_bank_account',
        'delete_bank_account',
    ];

    public function __construct(
        private BudgetCalculator $calculator,
        private CategoryRuleService $categoryRules,
        private PlannedTransactionMatcher $plannedTransactionMatcher,
    ) {}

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
        $notification = ! array_key_exists('id', $payload);

        if (! is_string($method)) {
            return $this->error($id, -32600, 'Invalid Request: "method" must be a string.');
        }

        $response = match ($method) {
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
                    .'Read-only tokens can list budgets, computed realized amounts, transactions, planned transactions '
                    .'with match suggestions, reallocations, bank account status and category rules. Full-control tokens '
                    .'can also manage budgets, transactions, planned transactions, reallocations and category rules, '
                    .'and sync, rename or delete existing bank accounts. Bank credentials are never accepted or returned.',
            ]),
            'ping' => $this->result($id, new \stdClass),
            'tools/list' => $this->result($id, ['tools' => $this->toolDefinitions()]),
            'tools/call' => $this->toolsCall($id, $payload['params'] ?? null, $user, $scope),
            default => $this->error($id, -32601, "Method not found: {$method}"),
        };

        return $notification ? null : $response;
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
            'list_planned_transactions' => $this->listPlannedTransactions($user, $args),
            'list_reallocations' => $this->listReallocations($user, $args),
            'list_bank_accounts' => $this->listBankAccounts($user),
            'list_category_rules' => $this->listCategoryRules($user),
            'create_budget' => $this->createBudget($user, $args),
            'update_budget_month' => $this->updateBudgetMonth($user, $args),
            'create_transaction' => $this->createTransaction($user, $args),
            'create_planned_transaction' => $this->createPlannedTransaction($user, $args),
            'complete_planned_transaction' => $this->completePlannedTransaction($user, $args),
            'update_transaction' => $this->updateTransaction($user, $args),
            'delete_transaction' => $this->deleteTransaction($user, $args),
            'create_reallocation' => $this->createReallocation($user, $args),
            'delete_budget' => $this->deleteBudget($user, $args),
            'create_category_rule' => $this->createCategoryRule($user, $args),
            'update_category_rule' => $this->updateCategoryRule($user, $args),
            'delete_category_rule' => $this->deleteCategoryRule($user, $args),
            'apply_category_rules' => $this->applyCategoryRules($user),
            'sync_bank_account' => $this->syncBankAccount($user, $args),
            'rename_bank_account' => $this->renameBankAccount($user, $args),
            'delete_bank_account' => $this->deleteBankAccount($user, $args),
            default => throw new McpToolException("Unknown tool: {$name}"),
        };
    }

    // ------------------------------------------------------------------
    // Read tools (available to read-only and full-control tokens)
    // ------------------------------------------------------------------

    private function currentEnvelopeMonth(Budget $budget): Carbon
    {
        $latest = $budget->months()->max('month');
        $latestMonth = $latest !== null
            ? Carbon::parse($latest)->startOfMonth()
            : $budget->start_month->copy()->startOfMonth();
        $now = Carbon::now()->startOfMonth();

        return $latestMonth->gt($now) ? $latestMonth : $now;
    }

    private function listBudgets(User $user): array
    {
        $budgets = Budget::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (Budget $budget) => [
                'id' => $budget->id,
                'name' => $budget->name,
                'start_month' => $budget->start_month->format('Y-m'),
                'start_amount' => (float) $budget->start_amount,
                'envelope' => $this->calculator->tailTotal($budget, $this->currentEnvelopeMonth($budget)),
                'net_borrowed' => $this->calculator->netBorrowed($budget),
            ])
            ->values()
            ->all();

        return ['budgets' => $budgets];
    }

    private function getBudget(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');

        $realizedByMonth = $this->calculator->realizedByMonth($budget);
        $months = $budget->months()->orderBy('month', 'asc')->get()
            ->map(fn ($m) => [
                'month' => $m->month->format('Y-m'),
                'budgeted_amount' => (float) $m->budgeted_amount,
                'realized_amount' => $realizedByMonth[$m->month->format('Y-m')] ?? 0.0,
                'envelope' => $this->calculator->tailTotal($budget, $m->month, $realizedByMonth),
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
            'envelope' => $this->calculator->tailTotal($budget, $this->currentEnvelopeMonth($budget)),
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

        $query = $this->ownTransactionsQuery($user)->with(['budget', 'bankAccount']);

        if (array_key_exists('budget_id', $args)) {
            $budget = $this->ownBudget($user, $args, 'budget_id');
            $query->where('budget_id', $budget->id);
        } elseif ($this->optionalBoolean($args, 'uncategorized')) {
            $query->whereNull('budget_id');
        }

        $transactions = $query
            ->whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (Transaction $t) => $this->serializeTransaction($t))
            ->values()
            ->all();

        return [
            'month' => $month->format('Y-m'),
            'total' => (float) array_sum(array_column($transactions, 'net_amount')),
            'transactions' => $transactions,
        ];
    }

    private function listPlannedTransactions(User $user, array $args): array
    {
        $status = $args['status'] ?? 'all';
        if (! is_string($status) || ! in_array($status, ['all', 'pending', 'completed'], true)) {
            throw new McpToolException("Argument 'status' must be one of: all, pending, completed.");
        }

        $type = $args['type'] ?? 'all';
        if (! is_string($type) || ! in_array($type, ['all', Transaction::TYPE_DEBIT, Transaction::TYPE_CREDIT, Transaction::TYPE_REFUND], true)) {
            throw new McpToolException("Argument 'type' must be one of: all, debit, credit, refund.");
        }

        $query = $this->ownPlannedTransactionsQuery($user)->with([
            'budget',
            'bankAccount',
            'matchedTransaction.budget',
            'matchedTransaction.bankAccount',
        ]);

        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($type !== 'all') {
            $query->where('transaction_type', $type);
        }
        if (array_key_exists('budget_id', $args)) {
            $query->where('budget_id', $this->ownBudget($user, $args, 'budget_id')->id);
        }

        $transactions = $query
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Transaction::STATUS_PENDING])
            ->orderBy('planned_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Transaction $transaction) => $this->serializePlannedTransaction($transaction, $user))
            ->values()
            ->all();

        return [
            'total' => count($transactions),
            'planned_transactions' => $transactions,
        ];
    }

    private function listReallocations(User $user, array $args): array
    {
        $query = Reallocation::query()->where(function ($q) use ($user) {
            $q->whereHas('recipient', fn ($budget) => $budget->where('user_id', $user->id))
                ->orWhereHas('source', fn ($budget) => $budget->where('user_id', $user->id));
        });

        if (array_key_exists('budget_id', $args)) {
            $budget = $this->ownBudget($user, $args, 'budget_id');
            $query->where(fn ($q) => $q
                ->where('recipient_budget_id', $budget->id)
                ->orWhere('source_budget_id', $budget->id));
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

    private function listBankAccounts(User $user): array
    {
        $accounts = BankAccount::where('user_id', $user->id)
            ->orderBy('name')
            ->get()
            ->map(fn (BankAccount $account) => $this->serializeBankAccount($account))
            ->values()
            ->all();

        return ['bank_accounts' => $accounts];
    }

    private function listCategoryRules(User $user): array
    {
        $rules = CategoryRule::where('user_id', $user->id)
            ->with('budget')
            ->orderBy('id')
            ->get()
            ->map(fn (CategoryRule $rule) => $this->serializeCategoryRule($rule))
            ->values()
            ->all();

        return ['category_rules' => $rules];
    }

    private function serializeTransaction(Transaction $transaction): array
    {
        $amount = (float) $transaction->amount;

        return [
            'id' => $transaction->id,
            'budget_id' => $transaction->budget_id,
            'budget_name' => $transaction->budget?->name,
            'date' => $transaction->date->format('Y-m-d'),
            'status' => $transaction->status,
            'transaction_type' => $transaction->transaction_type,
            'planned_date' => $transaction->planned_date?->format('Y-m-d'),
            'actual_date' => $transaction->actual_date?->format('Y-m-d'),
            'amount' => $amount,
            'is_credit' => (bool) $transaction->is_credit,
            'net_amount' => $transaction->is_credit ? $amount : -$amount,
            'description' => $transaction->description,
            'bank_account_id' => $transaction->bank_account_id,
            'bank_account_name' => $transaction->bankAccount?->name,
            'synced' => $transaction->bank_account_id !== null,
        ];
    }

    private function serializePlannedTransaction(Transaction $transaction, User $user): array
    {
        $data = $this->serializeTransaction($transaction);
        $data['overdue'] = $this->plannedTransactionMatcher->isOverduePending($transaction);
        $data['matched_transaction_id'] = $transaction->matched_transaction_id;
        $data['matched_transaction'] = $transaction->matchedTransaction
            ? $this->serializeTransaction($transaction->matchedTransaction)
            : null;
        $data['matching_transactions'] = $this->plannedTransactionMatcher
            ->suggestionsFor($transaction, $user->id)
            ->map(fn (Transaction $match) => $this->serializeTransaction($match))
            ->values()
            ->all();

        return $data;
    }

    private function serializeBankAccount(BankAccount $account): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'backend' => $account->backend,
            'account_id' => $account->account_id,
            'sync_status' => $account->sync_status,
            'sync_result' => $account->sync_result,
            'sync_since' => $account->sync_since?->format('Y-m-d'),
            'last_synced_at' => $account->last_synced_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function serializeCategoryRule(CategoryRule $rule): array
    {
        return [
            'id' => $rule->id,
            'pattern' => $rule->pattern,
            'budget_id' => $rule->budget_id,
            'budget_name' => $rule->budget?->name,
        ];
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
        $budgetMonth->update(['budgeted_amount' => $budgeted]);
        $realized = $this->calculator->realizedAtMonth($budget, $month);

        return [
            'budget_id' => $budget->id,
            'month' => $month->format('Y-m'),
            'budgeted_amount' => (float) $budgetMonth->budgeted_amount,
            'realized_amount' => $realized,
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
            'is_credit' => $this->optionalBoolean($args, 'is_credit'),
        ]);

        return $this->serializeTransaction($transaction);
    }

    private function createPlannedTransaction(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $plannedDate = $this->requireDate($args, 'planned_date');
        $amount = $this->requireAmount($args, 'amount', 0.01);
        $type = $args['transaction_type'] ?? null;
        if (! is_string($type) || ! in_array($type, [Transaction::TYPE_DEBIT, Transaction::TYPE_CREDIT, Transaction::TYPE_REFUND], true)) {
            throw new McpToolException("Argument 'transaction_type' must be one of: debit, credit, refund.");
        }
        $description = array_key_exists('description', $args) && $args['description'] !== null
            ? $this->requireString($args, 'description')
            : null;

        $transaction = Transaction::create([
            'budget_id' => $budget->id,
            'date' => $plannedDate->format('Y-m-d'),
            'planned_date' => $plannedDate->format('Y-m-d'),
            'actual_date' => null,
            'amount' => $amount,
            'description' => $description,
            'transaction_type' => $type,
            'is_credit' => $type !== Transaction::TYPE_DEBIT,
            'status' => Transaction::STATUS_PENDING,
        ]);

        return $this->serializePlannedTransaction($transaction->load([
            'budget',
            'bankAccount',
            'matchedTransaction.budget',
            'matchedTransaction.bankAccount',
        ]), $user);
    }

    private function completePlannedTransaction(User $user, array $args): array
    {
        $transaction = $this->ownPlannedTransaction($user, $args);
        if ($transaction->status !== Transaction::STATUS_PENDING) {
            throw new McpToolException('Only a pending planned transaction can be completed.');
        }

        $hasActualDate = array_key_exists('actual_date', $args) && $args['actual_date'] !== null;
        $hasMatchedTransaction = array_key_exists('matched_transaction_id', $args) && $args['matched_transaction_id'] !== null;
        if ($hasActualDate === $hasMatchedTransaction) {
            throw new McpToolException("Provide exactly one of 'actual_date' or 'matched_transaction_id'.");
        }

        if ($hasMatchedTransaction) {
            try {
                $transaction = $this->plannedTransactionMatcher->matchTransaction(
                    $transaction,
                    $this->requireId($args, 'matched_transaction_id'),
                    $user->id
                );
            } catch (InvalidArgumentException $e) {
                throw new McpToolException($e->getMessage());
            }
        } else {
            $actualDate = $this->requireDate($args, 'actual_date');
            $transaction->update([
                'status' => Transaction::STATUS_COMPLETED,
                'actual_date' => $actualDate->format('Y-m-d'),
                'date' => $actualDate->format('Y-m-d'),
                'matched_transaction_id' => null,
            ]);
        }

        return $this->serializePlannedTransaction($transaction->load([
            'budget',
            'bankAccount',
            'matchedTransaction.budget',
            'matchedTransaction.bankAccount',
        ]), $user);
    }

    private function updateTransaction(User $user, array $args): array
    {
        $transaction = $this->ownTransaction($user, $args);
        $changes = [];

        if (array_key_exists('budget_id', $args)) {
            $changes['budget_id'] = $args['budget_id'] === null
                ? null
                : $this->ownBudget($user, $args, 'budget_id')->id;
        }
        if (array_key_exists('amount', $args)) {
            $changes['amount'] = $this->requireAmount($args, 'amount', 0.01);
        }
        if (array_key_exists('description', $args)) {
            $changes['description'] = $args['description'] === null
                ? null
                : $this->requireString($args, 'description');
        }
        if (array_key_exists('is_credit', $args)) {
            $changes['is_credit'] = $this->optionalBoolean($args, 'is_credit');
        }

        if ($changes === []) {
            throw new McpToolException('Provide at least one field to update.');
        }

        $transaction->update($changes);

        return $this->serializeTransaction($transaction);
    }

    private function deleteTransaction(User $user, array $args): array
    {
        $transaction = $this->ownTransaction($user, $args);
        $id = $transaction->id;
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

    private function createCategoryRule(User $user, array $args): array
    {
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $pattern = $this->requirePattern($args);
        $this->ensureCategoryRulePatternIsUnique($user, $pattern);

        try {
            $rule = CategoryRule::create([
                'user_id' => $user->id,
                'budget_id' => $budget->id,
                'pattern' => $pattern,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new McpToolException('A category rule with this pattern already exists.');
        }

        return $this->serializeCategoryRule($rule);
    }

    private function updateCategoryRule(User $user, array $args): array
    {
        $rule = $this->ownCategoryRule($user, $args);
        $budget = $this->ownBudget($user, $args, 'budget_id');
        $pattern = $this->requirePattern($args);
        $this->ensureCategoryRulePatternIsUnique($user, $pattern, $rule->id);

        try {
            $rule->update([
                'budget_id' => $budget->id,
                'pattern' => $pattern,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new McpToolException('A category rule with this pattern already exists.');
        }

        return $this->serializeCategoryRule($rule);
    }

    private function deleteCategoryRule(User $user, array $args): array
    {
        $rule = $this->ownCategoryRule($user, $args);
        $id = $rule->id;
        $rule->delete();

        return ['deleted' => true, 'id' => $id];
    }

    private function applyCategoryRules(User $user): array
    {
        return ['categorized' => $this->categoryRules->applyToUncategorized($user)];
    }

    private function syncBankAccount(User $user, array $args): array
    {
        $account = $this->ownBankAccount($user, $args);
        $key = 'mcp-bank-sync:'.$user->id.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw new McpToolException('Too many bank sync attempts. Please retry later.');
        }

        if (! BankAccount::claimSync($account->id)) {
            throw new McpToolException("A sync is already in progress for this bank account ({$account->name}).");
        }

        RateLimiter::hit($key, 60);
        SyncBankAccount::dispatch($account->id);

        return [
            'queued' => true,
            'bank_account' => $this->serializeBankAccount($account->fresh()),
        ];
    }

    private function renameBankAccount(User $user, array $args): array
    {
        $account = $this->ownBankAccount($user, $args);
        $account->update(['name' => $this->requireString($args, 'name')]);

        return $this->serializeBankAccount($account);
    }

    private function deleteBankAccount(User $user, array $args): array
    {
        $account = $this->ownBankAccount($user, $args);
        $id = $account->id;
        $account->delete();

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

    private function ownTransactionsQuery(User $user)
    {
        return Transaction::completed()->where(function ($q) use ($user) {
            $q->whereHas('budget', fn ($budget) => $budget->where('user_id', $user->id))
                ->orWhereHas('bankAccount', fn ($account) => $account->where('user_id', $user->id));
        });
    }

    private function ownPlannedTransactionsQuery(User $user)
    {
        return Transaction::planned()->whereHas('budget', fn ($budget) => $budget->where('user_id', $user->id));
    }

    private function ownPlannedTransaction(User $user, array $args): Transaction
    {
        $id = $this->requireId($args, 'transaction_id');
        $transaction = $this->ownPlannedTransactionsQuery($user)->find($id);

        if (! $transaction) {
            throw new McpToolException("Planned transaction {$id} not found.");
        }

        return $transaction;
    }

    private function ownTransaction(User $user, array $args): Transaction
    {
        $id = $this->requireId($args, 'transaction_id');
        $transaction = $this->ownTransactionsQuery($user)->find($id);

        if (! $transaction) {
            throw new McpToolException("Transaction {$id} not found.");
        }

        return $transaction;
    }

    private function ownBankAccount(User $user, array $args): BankAccount
    {
        $id = $this->requireId($args, 'bank_account_id');
        $account = BankAccount::where('user_id', $user->id)->find($id);

        if (! $account) {
            throw new McpToolException("Bank account {$id} not found.");
        }

        return $account;
    }

    private function ownCategoryRule(User $user, array $args): CategoryRule
    {
        $id = $this->requireId($args, 'category_rule_id');
        $rule = CategoryRule::where('user_id', $user->id)->find($id);

        if (! $rule) {
            throw new McpToolException("Category rule {$id} not found.");
        }

        return $rule;
    }

    private function requirePattern(array $args): string
    {
        return mb_strtolower(trim($this->requireString($args, 'pattern')));
    }

    private function ensureCategoryRulePatternIsUnique(User $user, string $pattern, ?int $ignoreId = null): void
    {
        $query = CategoryRule::where('user_id', $user->id)->where('pattern', $pattern);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw new McpToolException('A category rule with this pattern already exists.');
        }
    }

    private function optionalBoolean(array $args, string $key): bool
    {
        if (! array_key_exists($key, $args)) {
            return false;
        }

        if (! is_bool($args[$key])) {
            throw new McpToolException("Argument '{$key}' must be a boolean.");
        }

        return $args[$key];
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

        $amount = (float) $value;
        if (! is_finite($amount)) {
            throw new McpToolException("Argument '{$key}' must be a finite number.");
        }
        if ($amount < $min) {
            throw new McpToolException("Argument '{$key}' must be at least {$min}.");
        }
        if ($amount > self::MAX_AMOUNT) {
            $max = number_format(self::MAX_AMOUNT, 2, '.', '');
            throw new McpToolException("Argument '{$key}' must be at most {$max}.");
        }

        return $amount;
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
        $bankAccountId = ['type' => 'integer', 'description' => 'ID of one of your bank accounts'];
        $categoryRuleId = ['type' => 'integer', 'description' => 'ID of one of your category rules'];
        $transactionId = ['type' => 'integer', 'description' => 'ID of one of your transactions'];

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
                'description' => 'List one month of manual and bank-synced transactions, including uncategorized rows, with credits positive and debits negative in the net total. Optional filters: one budget or uncategorized only.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'description' => 'Month in YYYY-MM format (defaults to the current month)'],
                        'budget_id' => $budgetId,
                        'uncategorized' => ['type' => 'boolean', 'description' => 'Only return transactions without a budget; ignored when budget_id is provided'],
                    ],
                    'required' => [],
                ],
            ],
            [
                'name' => 'list_planned_transactions',
                'description' => 'List planned transactions with status, planning metadata, matched actual transactions, and suggestions for overdue pending rows. Suggestions include manual and bank-synced transactions with the same amount, category and direction, dated on or after the planned date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['all', 'pending', 'completed'], 'description' => 'Filter by status (defaults to all)'],
                        'type' => ['type' => 'string', 'enum' => ['all', 'debit', 'credit', 'refund'], 'description' => 'Filter by movement type (defaults to all)'],
                        'budget_id' => $budgetId,
                    ],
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
                'name' => 'list_bank_accounts',
                'description' => 'List your existing bank accounts and their sync status. Credentials are never returned.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'required' => []],
            ],
            [
                'name' => 'list_category_rules',
                'description' => 'List your automatic transaction categorization rules in match order.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'required' => []],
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
                'description' => 'Set the budgeted amount of one month (creates the month record if needed). Realized is computed from categorized transactions and cannot be set directly. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'budget_id' => $budgetId,
                        'month' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$', 'description' => 'Month in YYYY-MM format'],
                        'budgeted_amount' => ['type' => 'number', 'minimum' => 0],
                    ],
                    'required' => ['budget_id', 'month', 'budgeted_amount'],
                ],
            ],
            [
                'name' => 'create_transaction',
                'description' => 'Record a debit or credit categorized against one of your budgets. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'budget_id' => $budgetId,
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Date in YYYY-MM-DD format'],
                        'amount' => ['type' => 'number', 'exclusiveMinimum' => 0],
                        'description' => ['type' => 'string', 'description' => 'Optional description'],
                        'is_credit' => ['type' => 'boolean', 'description' => 'True for a credit/refund, false for a debit (default)'],
                    ],
                    'required' => ['budget_id', 'date', 'amount'],
                ],
            ],
            [
                'name' => 'create_planned_transaction',
                'description' => 'Create a pending planned debit, credit, or refund. It stays out of realized totals until completed. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'budget_id' => $budgetId,
                        'planned_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Expected date in YYYY-MM-DD format'],
                        'amount' => ['type' => 'number', 'exclusiveMinimum' => 0],
                        'transaction_type' => ['type' => 'string', 'enum' => ['debit', 'credit', 'refund']],
                        'description' => ['type' => ['string', 'null'], 'maxLength' => 255],
                    ],
                    'required' => ['budget_id', 'planned_date', 'amount', 'transaction_type'],
                ],
            ],
            [
                'name' => 'complete_planned_transaction',
                'description' => 'Complete a pending planned transaction with exactly one of an actual date or an available matching actual transaction ID. Matching is allowed for overdue plans and prevents double counting. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'transaction_id' => ['type' => 'integer', 'description' => 'ID of one of your planned transactions'],
                        'actual_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Actual date in YYYY-MM-DD format; cannot be combined with matched_transaction_id'],
                        'matched_transaction_id' => ['type' => 'integer', 'description' => 'ID of a suggested actual transaction; cannot be combined with actual_date'],
                    ],
                    'required' => ['transaction_id'],
                ],
            ],
            [
                'name' => 'update_transaction',
                'description' => 'Update a transaction amount, description, credit flag or budget. Set budget_id to null to uncategorize it; its date is immutable. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'transaction_id' => $transactionId,
                        'budget_id' => ['type' => ['integer', 'null'], 'description' => 'ID of one of your budgets, or null to uncategorize'],
                        'amount' => ['type' => 'number', 'exclusiveMinimum' => 0],
                        'description' => ['type' => ['string', 'null']],
                        'is_credit' => ['type' => 'boolean'],
                    ],
                    'required' => ['transaction_id'],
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
            [
                'name' => 'create_category_rule',
                'description' => 'Create a case-insensitive name rule that categorizes matching synced transactions into one of your budgets. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'pattern' => ['type' => 'string', 'maxLength' => 255],
                        'budget_id' => $budgetId,
                    ],
                    'required' => ['pattern', 'budget_id'],
                ],
            ],
            [
                'name' => 'update_category_rule',
                'description' => 'Change a category rule pattern or target budget. Existing transactions keep their category. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category_rule_id' => $categoryRuleId,
                        'pattern' => ['type' => 'string', 'maxLength' => 255],
                        'budget_id' => $budgetId,
                    ],
                    'required' => ['category_rule_id', 'pattern', 'budget_id'],
                ],
            ],
            [
                'name' => 'delete_category_rule',
                'description' => 'Delete a category rule without changing existing transactions. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['category_rule_id' => $categoryRuleId],
                    'required' => ['category_rule_id'],
                ],
            ],
            [
                'name' => 'apply_category_rules',
                'description' => 'Apply your rules to existing uncategorized bank-synced transactions. Already-categorized transactions are not changed. Requires a full-control token.',
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass, 'required' => []],
            ],
            [
                'name' => 'sync_bank_account',
                'description' => 'Queue a woob sync for an existing bank account, limited to 10 attempts per minute per user and IP. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['bank_account_id' => $bankAccountId],
                    'required' => ['bank_account_id'],
                ],
            ],
            [
                'name' => 'rename_bank_account',
                'description' => 'Rename an existing bank account without changing its credentials. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'bank_account_id' => $bankAccountId,
                        'name' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'required' => ['bank_account_id', 'name'],
                ],
            ],
            [
                'name' => 'delete_bank_account',
                'description' => 'Delete an existing bank account. Its synced transactions are kept but unlinked. Requires a full-control token.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['bank_account_id' => $bankAccountId],
                    'required' => ['bank_account_id'],
                ],
            ],
        ];
    }
}
