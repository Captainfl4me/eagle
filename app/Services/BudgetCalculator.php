<?php

namespace App\Services;

use App\Models\Budget;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Money-domain computations for a budget's cumulative envelope.
 *
 * Envelope at month M = start_amount
 *                       + Σ(months ≤ M: budgeted − realized)
 *                       + Σ(recipient reallocations ≤ M: +amount)
 *                       − Σ(source  reallocations ≤ M: +amount)
 *
 * realized is NOT stored anymore: it is computed on the fly from the
 * transactions categorized into the budget — debits count positively,
 * credits (refunds, income) negatively — see realizedByMonth().
 *
 * net_borrowed = Σ(out) − Σ(in) (positive ⇒ net lender).
 */
class BudgetCalculator
{
    /**
     * Cumulative envelope for the budget up to and including the given month.
     */
    public function envelopeAtMonth(Budget $budget, Carbon $month): float
    {
        return $this->tailTotal($budget, $month);
    }

    /**
     * Realized amounts per month (Y-m => float), computed from the
     * transactions categorized into the budget: debits positive, credits
     * negative. Months without transactions are absent from the map.
     *
     * @return array<string, float>
     */
    public function realizedByMonth(Budget $budget): array
    {
        $realized = [];

        foreach ($budget->transactions()->completed()->get(['date', 'amount', 'is_credit']) as $transaction) {
            $ym = $transaction->date->format('Y-m');
            $signed = $transaction->is_credit ? -(float) $transaction->amount : (float) $transaction->amount;
            $realized[$ym] = ($realized[$ym] ?? 0.0) + $signed;
        }

        return $realized;
    }

    /**
     * Realized amount of one month, from the categorized transactions.
     */
    public function realizedAtMonth(Budget $budget, Carbon $month): float
    {
        return $this->realizedByMonth($budget)[$month->format('Y-m')] ?? 0.0;
    }

    /**
     * The tail total for a specific month, including all reallocation effects.
     *
     * @param  array<string, float>|null  $realizedByMonth  precomputed map from
     *                                                      realizedByMonth(), to
     *                                                      avoid re-querying when
     *                                                      looping over months
     */
    public function tailTotal(Budget $budget, Carbon $month, ?array $realizedByMonth = null): float
    {
        $total = $budget->start_amount;
        $realizedByMonth ??= $this->realizedByMonth($budget);

        foreach ($budget->months()->get() as $m) {
            if ($m->month->lte($month)) {
                $total += $m->budgeted_amount - ($realizedByMonth[$m->month->format('Y-m')] ?? 0.0);
            }
        }

        // Money moved INTO this budget counts as income.
        foreach ($budget->reallocationsIn()->get() as $r) {
            if ($r->month->lte($month)) {
                $total += $r->amount;
            }
        }

        // Money moved OUT of this budget counts as an outflow.
        foreach ($budget->reallocationsOut()->get() as $r) {
            if ($r->month->lte($month)) {
                $total -= $r->amount;
            }
        }

        return $total;
    }

    /**
     * Months at which the cumulative envelope is negative.
     */
    public function negativeMonths(Budget $budget): Collection
    {
        $result = [];
        $realizedByMonth = $this->realizedByMonth($budget);

        foreach ($budget->months()->get() as $m) {
            if ($this->tailTotal($budget, $m->month, $realizedByMonth) < 0) {
                $result[] = $m->month;
            }
        }

        return collect($result);
    }

    /**
     * Net reallocation position: Σ(out) − Σ(in).
     * Positive means net lender; negative means net borrower.
     */
    public function netBorrowed(Budget $budget): float
    {
        $in = $budget->reallocationsIn()->sum('amount');
        $out = $budget->reallocationsOut()->sum('amount');

        return (float) ($out - $in);
    }
}
