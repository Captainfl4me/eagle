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
        Schema::table('bank_accounts', function (Blueprint $table) {
            // Async sync progress: null (never), queued, running, done, failed.
            $table->string('sync_status')->nullable();
            // Last sync summary ("imported 2, already known 5 (of 7)") or error message.
            $table->string('sync_result')->nullable();
            // Ignore woob operations older than this date (set when the account is added).
            $table->date('sync_since')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropColumn(['sync_status', 'sync_result', 'sync_since']);
        });
    }
};
