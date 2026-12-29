<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Services\BudgetCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $calculator = app(BudgetCalculator::class);
        $monthParam = $request->query('month');
        $month = is_string($monthParam) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)
            ? Carbon::createFromFormat('!Y-m', $monthParam)->startOfMonth()
            : now()->startOfMonth();

        $budgets = Budget::where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (Budget $budget) use ($calculator, $month) {
                $monthRecord = $budget->months()->where('month', $month)->first();
                $budget->month = $month;
                $budget->total = $calculator->tailTotal($budget, $month);
                $budget->net_borrowed = $calculator->netBorrowed($budget);
                $budget->negative_months = $calculator->negativeMonths($budget);
                $budget->budgeted = $monthRecord ? (float) $monthRecord->budgeted_amount : 0.0;
                $budget->realized = $monthRecord ? $calculator->realizedAtMonth($budget, $month) : 0.0;

                return $budget;
            });

        $alerts = $budgets->filter(fn (Budget $budget) => $budget->negative_months->isNotEmpty())->values();
        $envelope = [
            'labels' => $budgets->map(fn ($budget) => $budget->name)->values()->all(),
            'values' => $budgets->map(fn ($budget) => (float) $budget->total)->values()->all(),
        ];
        $cashflow = [
            'month' => $month->translatedFormat('F Y'),
            'labels' => $budgets->map(fn ($budget) => $budget->name)->values()->all(),
            'budgeted' => $budgets->map(fn ($budget) => $budget->budgeted)->values()->all(),
            'realized' => $budgets->map(fn ($budget) => $budget->realized)->values()->all(),
        ];
        $totals = [
            'envelope' => $budgets->sum(fn ($budget) => $budget->total),
            'budgeted' => $budgets->sum(fn ($budget) => $budget->budgeted),
            'realized' => $budgets->sum(fn ($budget) => $budget->realized),
        ];

        return view('dashboard', [
            'budgets' => $budgets,
            'alerts' => $alerts,
            'envelope' => $envelope,
            'cashflow' => $cashflow,
            'totals' => $totals,
            'month' => $month,
            'previousMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
        ]);
    }
}
