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
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')->cascadeOnDelete();
            $table->string('name'); // display label
            $table->string('backend'); // woob module name (e.g. "cragr")
            $table->string('account_id'); // woob account id within the backend
            $table->foreignId('default_budget_id')
                ->constrained('budgets')->cascadeOnDelete(); // category for imported transactions
            // Encrypted JSON of the woob module options (login, password, ...).
            // Null => fall back to the host's own woob config (~/.config/woob).
            $table->text('credentials')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'backend', 'account_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
