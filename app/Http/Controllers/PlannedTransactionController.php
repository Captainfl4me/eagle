<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Transaction;
use App\Services\PlannedTransactionMatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class PlannedTransactionController extends Controller
{
    public function __construct(private PlannedTransactionMatcher $matcher) {}

    public function index(Request $request)
    {
        $status = $this->filterValue($request->query('status'), ['all', 'pending', 'completed']);
        $type = $this->filterValue($request->query('type'), ['all', 'debit', 'credit', 'refund']);
        $budgetFilter = $this->budgetFilter($request->query('budget'));

        $transactions = $this->ownPlannedTransactions()
            ->with(['budget', 'matchedTransaction'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($type !== 'all', fn ($query) => $query->where('transaction_type', $type))
            ->when($budgetFilter, fn ($query) => $query->where('budget_id', $budgetFilter->id))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Transaction::STATUS_PENDING])
            ->orderBy('planned_date')
            ->orderBy('id')
            ->get();

        $pending = $transactions->where('status', Transaction::STATUS_PENDING);
        $completed = $transactions->where('status', Transaction::STATUS_COMPLETED);
        $budgets = Budget::where('user_id', Auth::id())->orderBy('name')->get();
        $matchSuggestions = $pending->mapWithKeys(fn (Transaction $transaction) => [
            $transaction->id => $this->matcher->suggestionsFor($transaction, Auth::id()),
        ]);

        return view('planned-transactions.index', [
            'transactions' => $transactions,
            'pendingTransactions' => $pending->values(),
            'completedTransactions' => $completed->values(),
            'matchSuggestions' => $matchSuggestions,
            'budgets' => $budgets,
            'status' => $status,
            'type' => $type,
            'budgetFilter' => $budgetFilter,
            'hasFilters' => $status !== 'all' || $type !== 'all' || $budgetFilter !== null,
            'pendingTotal' => $pending->sum(fn (Transaction $transaction) => $transaction->signedAmount()),
            'completedTotal' => $completed->sum(fn (Transaction $transaction) => $transaction->signedAmount()),
            'pendingCount' => $pending->count(),
            'completedCount' => $completed->count(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request, 'storePlannedTransaction');
        $budget = $this->ownBudget($data['budget_id']);

        if (! $budget) {
            return $this->validationRedirect($request, 'budget_id', 'The selected budget is invalid.', 'storePlannedTransaction');
        }

        Transaction::create([
            'budget_id' => $budget->id,
            'date' => $data['planned_date'],
            'planned_date' => $data['planned_date'],
            'actual_date' => null,
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
            'transaction_type' => $data['transaction_type'],
            'is_credit' => $data['transaction_type'] !== Transaction::TYPE_DEBIT,
            'status' => Transaction::STATUS_PENDING,
        ]);

        return $this->redirectToIndex($request, 'Planned transaction added. It is not included in realized totals yet.');
    }

    public function update(Request $request, $id)
    {
        $transaction = $this->ownPlannedTransactions()->findOrFail($id);
        $data = $this->validatedData($request, 'updatePlannedTransaction');
        $budget = $this->ownBudget($data['budget_id']);

        if (! $budget) {
            return $this->validationRedirect($request, 'budget_id', 'The selected budget is invalid.', 'updatePlannedTransaction');
        }

        $isCompleted = $transaction->status === Transaction::STATUS_COMPLETED;
        $actualDate = $isCompleted
            ? ($transaction->matched_transaction_id !== null
                ? $transaction->matchedTransaction->date->format('Y-m-d')
                : ($data['actual_date'] ?? $transaction->actual_date?->format('Y-m-d') ?? $transaction->date->format('Y-m-d')))
            : null;

        $transaction->update([
            'budget_id' => $budget->id,
            'date' => $isCompleted ? $actualDate : $data['planned_date'],
            'planned_date' => $data['planned_date'],
            'actual_date' => $actualDate,
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
            'transaction_type' => $data['transaction_type'],
            'is_credit' => $data['transaction_type'] !== Transaction::TYPE_DEBIT,
        ]);

        return $this->redirectToIndex($request, 'Planned transaction updated.');
    }

    public function complete(Request $request, $id)
    {
        $transaction = $this->ownPlannedTransactions()->findOrFail($id);
        abort_unless($transaction->status === Transaction::STATUS_PENDING, 422);

        $data = $request->validateWithBag('completePlannedTransaction', [
            'actual_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $transaction->update([
            'status' => Transaction::STATUS_COMPLETED,
            'actual_date' => $data['actual_date'],
            'date' => $data['actual_date'],
            'matched_transaction_id' => null,
        ]);

        return $this->redirectToIndex($request, 'Transaction confirmed. It is now included in realized totals.');
    }

    public function matchTransaction(Request $request, $id)
    {
        $transaction = $this->ownPlannedTransactions()->findOrFail($id);
        $data = $request->validateWithBag('matchPlannedTransaction', [
            'matched_transaction_id' => ['required', 'integer'],
            'transaction_id' => ['nullable', 'integer'],
        ]);

        try {
            $this->matcher->matchTransaction($transaction, $data['matched_transaction_id'], Auth::id());
        } catch (InvalidArgumentException $e) {
            return $this->validationRedirect(
                $request,
                'matched_transaction_id',
                $e->getMessage(),
                'matchPlannedTransaction'
            );
        }

        return $this->redirectToIndex($request, 'Transaction matched and confirmed. The actual transaction is included in totals once.');
    }

    public function reopen(Request $request, $id)
    {
        $transaction = $this->ownPlannedTransactions()->findOrFail($id);
        abort_unless($transaction->status === Transaction::STATUS_COMPLETED, 422);

        $wasMatched = $transaction->matched_transaction_id !== null;
        $transaction->update([
            'status' => Transaction::STATUS_PENDING,
            'actual_date' => null,
            'date' => $transaction->planned_date,
            'matched_transaction_id' => null,
        ]);

        return $this->redirectToIndex($request, $wasMatched
            ? 'Transaction moved back to pending. The matched actual transaction remains in your activity.'
            : 'Transaction moved back to pending and removed from realized totals.');
    }

    public function destroy(Request $request, $id)
    {
        $transaction = $this->ownPlannedTransactions()->findOrFail($id);
        $wasMatched = $transaction->matched_transaction_id !== null;
        $transaction->delete();

        return $this->redirectToIndex($request, $wasMatched
            ? 'Planned transaction deleted. The matched actual transaction was kept.'
            : 'Planned transaction deleted.');
    }

    private function validatedData(Request $request, string $bag): array
    {
        return $request->validateWithBag($bag, [
            'budget_id' => ['required', 'integer'],
            'planned_date' => ['required', 'date_format:Y-m-d'],
            'actual_date' => ['nullable', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'transaction_type' => ['required', Rule::in([Transaction::TYPE_DEBIT, Transaction::TYPE_CREDIT, Transaction::TYPE_REFUND])],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function ownBudget($id): ?Budget
    {
        return Budget::where('user_id', Auth::id())->find($id);
    }

    private function ownPlannedTransactions()
    {
        return Transaction::planned()->whereHas('budget', function ($query) {
            $query->where('user_id', Auth::id());
        });
    }

    private function budgetFilter($id): ?Budget
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        return Budget::where('user_id', Auth::id())->findOrFail($id);
    }

    private function filterValue($value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : 'all';
    }

    private function validationRedirect(Request $request, string $field, string $message, string $bag)
    {
        return redirect()->route('planned-transactions.index', $this->filterParams($request))
            ->withErrors([$field => $message], $bag)
            ->withInput();
    }

    private function redirectToIndex(Request $request, string $message)
    {
        return redirect()->route('planned-transactions.index', $this->filterParams($request))->with('status', $message);
    }

    private function filterParams(Request $request): array
    {
        $params = [];
        $status = $request->input('filter_status', $request->query('status'));
        $type = $request->input('filter_type', $request->query('type'));
        $budget = $request->input('filter_budget', $request->query('budget'));

        if (is_string($status) && in_array($status, ['pending', 'completed'], true)) {
            $params['status'] = $status;
        }
        if (is_string($type) && in_array($type, ['debit', 'credit', 'refund'], true)) {
            $params['type'] = $type;
        }
        if (is_string($budget) && ctype_digit($budget) && (int) $budget > 0) {
            $params['budget'] = $budget;
        }

        return $params;
    }
}
