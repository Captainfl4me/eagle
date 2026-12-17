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
        Schema::create('category_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The budget matching transactions are auto-categorized into.
            // Deleting the budget deletes its rules (never dangling).
            $table->foreignId('budget_id')->constrained()->cascadeOnDelete();
            // Case-insensitive substring matched against the transaction
            // description; stored lowercased so the unique index is exact.
            $table->string('pattern');
            $table->timestamps();

            $table->unique(['user_id', 'pattern']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_rules');
    }
};
