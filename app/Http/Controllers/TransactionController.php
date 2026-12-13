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

        $transactions = Transaction::whereHas('budget', function ($q) {
            $q->where('user_id', Auth::id());
        })
            ->with('budget')
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $budgets = Budget::where('user_id', Auth::id())
            ->orderBy('name')
            ->get();

        return view('transactions.index', [
            'transactions' => $transactions,
            'budgets' => $budgets,
            'month' => $month,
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

        $data = $request->validate([
            'budget_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$monthStart}", "before_or_equal:{$monthEnd}"],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        // The budget (category) must be one of the user's own budgets.
        $budget = Budget::where('user_id', Auth::id())->find($data['budget_id']);
        if (! $budget) {
            return redirect()->back()
                ->withErrors(['budget_id' => 'The selected budget is invalid.'])
                ->withInput();
        }

        Transaction::create([
            'budget_id' => $budget->id,
            'date' => $data['date'],
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->route('transactions.index', ['month' => $month])
            ->with('status', 'Transaction added.');
    }

    /**
     * Update an existing transaction (amount and description only; the date is immutable).
     */
    public function update(Request $request, $id)
    {
        $transaction = Transaction::whereHas('budget', function ($q) {
            $q->where('user_id', Auth::id());
        })->findOrFail($id);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $transaction->update([
            'amount' => $data['amount'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect()->route('transactions.index', ['month' => $transaction->date->format('Y-m')])
            ->with('status', 'Transaction updated.');
    }

    /**
     * Delete a transaction.
     */
    public function destroy($id)
    {
        $transaction = Transaction::whereHas('budget', function ($q) {
            $q->where('user_id', Auth::id());
        })->findOrFail($id);

        $month = $transaction->date->format('Y-m');
        $transaction->delete();

        return redirect()->route('transactions.index', ['month' => $month])
            ->with('status', 'Transaction deleted.');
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
