<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('budget_months', function (Blueprint $table) {
            // Realized amounts are no longer stored: they are computed on the
            // fly from the transactions categorized into the budget (debits
            // minus credits), per BudgetCalculator. Manual entries are dropped.
            $table->dropColumn('realized_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('budget_months', function (Blueprint $table) {
            $table->decimal('realized_amount', 15, 2)->default(0);
        });
    }
};
