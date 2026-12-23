<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('matched_transaction_id')
                ->nullable()
                ->after('actual_date')
                ->unique()
                ->constrained('transactions')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['matched_transaction_id']);
            $table->dropConstrainedForeignId('matched_transaction_id');
        });
    }
};
