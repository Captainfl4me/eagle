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
        Schema::table('transactions', function (Blueprint $table) {
            // budget_id becomes nullable: bank-synced transactions start
            // uncategorized and are categorized manually on /transactions.
            // Manual transactions still always require a budget (validated in the controller).
            // (->change() rebuilds the table on SQLite, keeping the FK and indexes.)
            $table->foreignId('budget_id')->nullable()->change();

            // Null for manually created transactions; set for bank-synced ones.
            // Deleting the bank account keeps the transactions (unlinked).
            $table->foreignId('bank_account_id')
                ->nullable()
                ->constrained('bank_accounts')->nullOnDelete();
            // woob operation id — dedup key so re-syncing never duplicates.
            $table->string('external_id')->nullable();
            // true when the bank amount was positive (income), false for expenses
            $table->boolean('is_credit')->default(false);

            // NULLs stay distinct in unique indexes on SQLite/MySQL/PostgreSQL,
            // so manual transactions (both columns NULL) are unaffected.
            $table->unique(['bank_account_id', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['bank_account_id', 'external_id']);
            $table->dropConstrainedForeignId('bank_account_id');
            $table->dropColumn(['external_id', 'is_credit']);
            $table->foreignId('budget_id')->nullable(false)->change();
        });
    }
};
