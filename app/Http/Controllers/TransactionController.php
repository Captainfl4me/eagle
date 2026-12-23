<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class TransactionController extends Controller
{
    /**
     * List the transactions of a month (?month=YYYY-MM), grouped by budget.
     */
    public function index(Request $request)
    {
        $month = $this->normalizeMonth($request->query('month'));
        [$monthStart, $monthEnd] = $this->monthBounds($month);

        // Optional filter: show only the synced transactions not yet in a budget.
        $uncategorizedOnly = $request->query('filter') === 'uncategorized';

        // Optional per-budget filter (?budget=ID); takes precedence over the
        // uncategorized toggle. Unknown or foreign budgets 404 like every
        // other owner-scoped resource.
        $budgetFilter = null;
        $budgetParam = $request->query('budget');
        if (is_string($budgetParam) && $budgetParam !== '') {
            $budgetFilter = Budget::where('user_id', Auth::id())->find($budgetParam);
            abort_if($budgetFilter === null, 404);
            $uncategorizedOnly = false;
        }

        $transactions = $this->ownTransactions()
            ->with(['budget', 'bankAccount', 'matchedPlans'])
            ->when($budgetFilter, fn ($q) => $q->where('budget_id', $budgetFilter->id))
            ->when(! $budgetFilter && $uncategorizedOnly, fn ($q) => $q->whereNull('budget_id'))
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $budgets = Budget::where('user_id', Auth::id())
            ->orderBy('name')
            ->get();

        // Net total of the month: credits count positively, debits negatively
        // (amounts are stored as absolute values + the is_credit flag).
        $total = $transactions->sum(function ($t) {
            return ($t->is_credit ? 1 : -1) * (float) $t->amount;
        });

        return view('transactions.index', [
            'transactions' => $transactions,
            'budgets' => $budgets,
            'month' => $month,
            'total' => $total,
            'uncategorizedOnly' => $uncategorizedOnly,
            'budgetFilter' => $budgetFilter,
            'prevMonth' => Carbon::parse($month.'-01')->subMonth()->format('Y-m'),
            'nextMonth' => Carbon::parse($month.'-01')->addMonth()->format('Y-m'),
        ]);
    }

    /**
     * Store a new transaction in the selected month.
     */
    public function store(Request $request)
    {
        $month = $this->normalizeMonth($request->query('month'));
        [$monthStart, $monthEnd] = $this->monthBounds($month);

        // Scoped to a named bag so the add-transaction modal can reopen on a
        // failed store without reacting to inline edit errors (default bag).
        $data = $request->validateWithBag('storeTransaction', [
            'budget_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$monthStart}", "before_or_equal:{$monthEnd}"],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        // The budget (category) must be one of the user's own budgets.
        $budget = Budget::where('user_id', Auth::id())->find($data['budget_id']);
        if (! $budget) {
            return redirect()->back()
                ->withErrors(['budget_id' => __('messages.budget_invalid')], 'storeTransaction')
                ->withInput();
        }

        Transaction::create([
            'budget_id' => $budget->id,
            'date' => $data['date'],
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->route('transactions.index', ['month' => $month])
            ->with('status', __('messages.transaction_added'));
    }

    /**
     * Update an existing transaction (amount, description and budget; the date is immutable).
     */
    public function update(Request $request, $id)
    {
        $transaction = $this->ownTransactions()->findOrFail($id);

        $data = $request->validate([
            'budget_id' => ['sometimes', 'nullable', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:255'],
            // Carried by hidden inputs so the filtered view survives a save.
            'filter' => ['sometimes', 'string'],
            'budget' => ['sometimes', 'nullable', 'integer'],
        ]);

        // Re-categorization is allowed (including un-categorizing, budget_id null),
        // but only into one of the user's own budgets.
        if (array_key_exists('budget_id', $data) && $data['budget_id'] !== null) {
            $budget = Budget::where('user_id', Auth::id())->find($data['budget_id']);
            if (! $budget) {
                return redirect()->route('transactions.index', ['month' => $transaction->date->format('Y-m')])
                    ->withErrors(['budget_id' => __('messages.budget_invalid')])
                    ->withInput();
            }
        }

        $transaction->update([
            'budget_id' => array_key_exists('budget_id', $data) ? $data['budget_id'] : $transaction->budget_id,
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->route('transactions.index', $this->indexParams(
            $transaction->date->format('Y-m'),
            $data['filter'] ?? null,
            isset($data['budget']) ? (int) $data['budget'] : null,
        ))->with('status', __('messages.transaction_updated'));
    }

    /**
     * Delete a transaction.
     */
    public function destroy(Request $request, $id)
    {
        $transaction = $this->ownTransactions()->findOrFail($id);

        $month = $transaction->date->format('Y-m');
        $filter = $request->input('filter');
        $budget = $request->input('budget');
        $transaction->delete();

        return redirect()->route('transactions.index', $this->indexParams(
            $month,
            is_string($filter) ? $filter : null,
            is_numeric($budget) ? (int) $budget : null,
        ))->with('status', __('messages.transaction_deleted'));
    }

    /**
     * Query parameters for a redirect back to the transactions list, keeping
     * the optional filters (uncategorized toggle, per-budget) active when
     * they were carried by the form.
     */
    private function indexParams(string $month, ?string $filter, ?int $budgetId = null): array
    {
        $params = ['month' => $month];

        if ($filter === 'uncategorized') {
            $params['filter'] = 'uncategorized';
        }

        if ($budgetId !== null) {
            $params['budget'] = $budgetId;
        }

        return $params;
    }

    /**
     * Transactions owned by the authenticated user: either categorized into one of
     * their budgets, or synced from one of their bank accounts (uncategorized).
     */
    private function ownTransactions()
    {
        return Transaction::completed()->where(function ($q) {
            $q->whereHas('budget', function ($b) {
                $b->where('user_id', Auth::id());
            })->orWhereHas('bankAccount', function ($a) {
                $a->where('user_id', Auth::id());
            });
        });
    }

    /**
     * Normalize the ?month= query parameter to a valid YYYY-MM (defaults to current month).
     */
    private function normalizeMonth(?string $month): string
    {
        if ($month && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return $month;
        }

        return now()->format('Y-m');
    }

    /**
     * First and last day (Y-m-d) of the given YYYY-MM month.
     */
    private function monthBounds(string $month): array
    {
        $start = Carbon::parse($month.'-01');

        return [$start->format('Y-m-d'), $start->endOfMonth()->format('Y-m-d')];
    }
}
