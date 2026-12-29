<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Reallocation;
use App\Services\BudgetCalculator;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BudgetController extends Controller
{
    /**
     * Maximum number of months a single range update may span.
     * Prevents a single request from mass-creating hundreds of thousands of
     * budget_months rows (e.g. from_month=2024-01, to_month=9999-12).
     */
    private const MAX_RANGE_MONTHS = 120;

    /**
     * Show the form to create a new budget.
     */
    public function create()
    {
        return view('budgets.create');
    }

    /**
     * Store a newly created budget.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_month' => ['required', 'date_format:Y-m'], // HTML month input returns YYYY-MM
            'start_amount' => ['required', 'numeric', 'min:0'],
        ]);

        // Convert month to a full date (first day of the month)
        $startMonth = $request->input('start_month').'-01';

        Budget::create([
            'user_id' => Auth::id(),
            'name' => $request->input('name'),
            'start_month' => $startMonth,
            'start_amount' => $request->input('start_amount'),
        ]);

        // Redirect to home with a simple flash message (optional)
        return redirect('/')->with('status', __('messages.budget_created'));
    }

    /**
     * Display a list of the authenticated user's budgets.
     */
    public function index()
    {
        $calculator = app(BudgetCalculator::class);
        $budgets = Budget::where('user_id', Auth::id())->orderBy('created_at', 'desc')->get()
            ->map(function (Budget $budget) use ($calculator) {
                $latest = $budget->months()->pluck('month')->max() ?? $budget->start_month;
                $budget->total = $calculator->tailTotal($budget, \max(now(), $latest));
                $budget->net_borrowed = $calculator->netBorrowed($budget);

                return $budget;
            });

        return view('budgets.index', compact('budgets'));
    }

    /**
     * Show details for a single budget.
     */
    public function show(Request $request, $id)
    {
        $budget = Budget::where('user_id', Auth::id())->findOrFail($id);
        // Load months for this budget ordered by month
        $months = $budget->months()->orderBy('month', 'asc')->get();

        // Determine the current displayed month (ignore malformed month params)
        $monthParam = $request->query('month');
        if (is_string($monthParam) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)) {
            $currentMonth = Carbon::createFromFormat('!Y-m', $monthParam)->startOfMonth();
        } else {
            // If there are no month records, default to the budget's start month.
            if ($budget->months()->count() === 0) {
                $currentMonth = $budget->start_month;
            } else {
                // Find the most recent month (from today back to the budget start) that already has a record.
                $today = now()->startOfMonth();
                $existing = $budget->months()->pluck('month')->map(fn ($d) => Carbon::parse($d)->format('Y-m'))->toArray();
                $cursor = $today->copy();
                $found = false;
                while ($cursor->gte($budget->start_month)) {
                    if (in_array($cursor->format('Y-m'), $existing)) {
                        $currentMonth = $cursor->copy();
                        $found = true;
                        break;
                    }
                    $cursor->subMonth();
                }
                if (! $found) {
                    $currentMonth = $budget->start_month;
                }
            }
        }
        // Ensure not before start month
        if ($currentMonth->lt($budget->start_month)) {
            $currentMonth = $budget->start_month;
        }
        // Get month record if it exists (do NOT auto‑create)
        $monthRecord = $budget->months()->where('month', $currentMonth)->first();

        // Pre-fill for the budgeted amount: the month's stored value if present,
        // otherwise the most recent month before it, otherwise 0.
        if ($monthRecord !== null) {
            $budgetedDefault = (float) $monthRecord->budgeted_amount;
        } else {
            $previousRecord = $budget->months()
                ->where('month', '<', $currentMonth->toDateString())
                ->orderBy('month', 'desc')
                ->first();
            $budgetedDefault = $previousRecord !== null ? (float) $previousRecord->budgeted_amount : 0.0;
        }

        // Compute total amount up to the selected month (including reallocations)
        $calculator = app(BudgetCalculator::class);
        $totalAmount = $calculator->envelopeAtMonth($budget, $currentMonth);
        $negativeMonths = $calculator->negativeMonths($budget);
        // Realized is computed from the categorized transactions, not stored.
        $realized = $calculator->realizedAtMonth($budget, $currentMonth);

        // Only reallocations for the currently displayed month.
        $reallocations = Reallocation::where(function ($q) use ($budget) {
            $q->where('recipient_budget_id', $budget->id)
                ->orWhere('source_budget_id', $budget->id);
        })
            ->where('month', $currentMonth->copy()->startOfMonth()->toDateString())
            ->with(['recipient', 'source'])
            ->orderBy('month', 'asc')
            ->get();

        // Selector: all other budgets of the user with their current net at the
        // selected month, sorted by net descending (negatives/zero not hidden).
        $selectorBudgets = Budget::where('user_id', Auth::id())->where('id', '!=', $budget->id)
            ->get()
            ->each(function (Budget $sb) use ($calculator, $currentMonth) {
                $sb->current_net = $calculator->tailTotal($sb, $currentMonth);
            })
            ->sortByDesc('current_net')
            ->values();

        return view('budgets.show', compact(
            'budget', 'months', 'currentMonth', 'monthRecord', 'budgetedDefault',
            'totalAmount', 'negativeMonths', 'realized',
            'reallocations', 'selectorBudgets'
        ));
    }

    /**
     * Update the budgeted amount for a specific month. Realized amounts are
     * computed from the categorized transactions and are not editable here.
     */
    public function updateMonth(Request $request, $id)
    {
        $budget = Budget::where('user_id', Auth::id())->findOrFail($id);
        $request->validate([
            'month' => ['required', 'date_format:Y-m-d'],
            'budgeted_amount' => ['required', 'numeric', 'min:0'],
        ]);
        $month = Carbon::parse($request->input('month'))->startOfMonth();
        // Enforce contiguous months: if this is not the start month, the previous month must already exist.
        if ($month->gt($budget->start_month)) {
            $prevMonth = $month->copy()->subMonth();
            $prevExists = $budget->months()->where('month', $prevMonth)->exists();
            if (! $prevExists) {
                return redirect()->back()->withErrors(['month' => __('messages.previous_month_required', ['month' => $prevMonth->format('Y‑m')])])->withInput();
            }
        }

        $budgetMonth = $budget->months()->firstOrCreate([
            'month' => $month,
        ]);
        $budgetMonth->update([
            'budgeted_amount' => $request->input('budgeted_amount'),
        ]);

        return redirect()->route('budgets.show', ['id' => $budget->id, 'month' => $month->format('Y-m')])->with('status', __('messages.month_updated'));
    }

    /**
     * Update the budgeted amount for a whole range of months.
     */
    public function updateMonthsRange(Request $request, $id)
    {
        $budget = Budget::where('user_id', Auth::id())->findOrFail($id);
        $request->validate([
            'from_month' => ['required', 'date_format:Y-m'],
            'to_month' => [
                'required',
                'date_format:Y-m',
                'after_or_equal:from_month',
                function (string $attribute, mixed $value, Closure $fail) use ($request) {
                    // This rule also runs when date_format already failed on either field,
                    // so bail out on anything that is not a strict YYYY-MM to avoid
                    // createFromFormat() throwing a 500 on garbage input.
                    $monthPattern = '/^\d{4}-(0[1-9]|1[0-2])$/';
                    $fromMonth = $request->input('from_month');
                    if (! is_string($fromMonth) || ! is_string($value)
                        || ! preg_match($monthPattern, $fromMonth) || ! preg_match($monthPattern, $value)) {
                        return; // the date_format rules already report the problem.
                    }

                    $months = (int) Carbon::createFromFormat('!Y-m', $fromMonth)->startOfMonth()
                        ->diffInMonths(Carbon::createFromFormat('!Y-m', $value)->startOfMonth());
                    if ($months > self::MAX_RANGE_MONTHS) {
                        $fail(__('messages.month_range_too_long', ['max' => self::MAX_RANGE_MONTHS]));
                    }
                },
            ],
            'budgeted_amount' => ['required', 'numeric', 'min:0'],
        ]);

        $from = Carbon::createFromFormat('!Y-m', $request->input('from_month'))->startOfMonth();
        $to = Carbon::createFromFormat('!Y-m', $request->input('to_month'))->startOfMonth();

        if ($from->lt($budget->start_month)) {
            return redirect()->back()->withErrors(['from_month' => __('messages.from_month_before_start', ['month' => $budget->start_month->format('Y-m')])]);
        }

        // Enforce contiguous months: if the range does not start at the start month,
        // the month right before the range must already exist.
        if ($from->gt($budget->start_month)) {
            $prevMonth = $from->copy()->subMonth();
            $prevExists = $budget->months()->where('month', $prevMonth)->exists();
            if (! $prevExists) {
                return redirect()->back()->withErrors(['from_month' => __('messages.previous_month_required', ['month' => $prevMonth->format('Y-m')])]);
            }
        }

        $count = 0;
        foreach (CarbonPeriod::create($from, '1 month', $to) as $month) {
            $budgetMonth = $budget->months()->firstOrCreate([
                'month' => $month->copy()->startOfMonth(),
            ]);
            $budgetMonth->budgeted_amount = $request->input('budgeted_amount');
            $budgetMonth->save();
            $count++;
        }

        return redirect()->route('budgets.show', ['id' => $budget->id, 'month' => $to->format('Y-m')])
            ->with('status', __('messages.months_range_updated', ['count' => $count]));
    }

    /**
     * Delete a budget and its month records.
     */
    public function destroy(Request $request, $id)
    {
        $budget = Budget::where('user_id', Auth::id())->findOrFail($id);
        $budget->months()->delete();
        $budget->delete();

        return redirect()->route('budgets.index')->with('status', __('messages.budget_deleted'));
    }
}
