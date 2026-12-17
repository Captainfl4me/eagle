<?php

namespace Tests;

use App\Models\Budget;
use App\Models\Transaction;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /**
     * File a transaction into a budget — realized amounts are computed from
     * the categorized transactions (debits minus credits), so tests model
     * past spending this way instead of a stored realized_amount.
     */
    protected function realize(Budget $budget, string $date, float $amount, bool $isCredit = false): Transaction
    {
        return Transaction::create([
            'budget_id' => $budget->id,
            'date' => $date,
            'amount' => $amount,
            'is_credit' => $isCredit,
        ]);
    }
}
