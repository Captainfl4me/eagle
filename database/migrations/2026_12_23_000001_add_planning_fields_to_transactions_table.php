<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('status')->default('completed')->after('is_credit');
            $table->date('planned_date')->nullable()->after('status');
            $table->date('actual_date')->nullable()->after('planned_date');
            $table->string('transaction_type')->default('debit')->after('actual_date');
            $table->index(['status', 'planned_date']);
        });

        DB::table('transactions')->where('is_credit', true)->update(['transaction_type' => 'credit']);
        DB::table('transactions')->update(['actual_date' => DB::raw('date')]);
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['status', 'planned_date']);
            $table->dropColumn(['status', 'planned_date', 'actual_date', 'transaction_type']);
        });
    }
};
