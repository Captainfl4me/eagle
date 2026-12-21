<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            // Set while every attempt runs and kept after failure/interruption,
            // so a retry disables early stopping until completion is confirmed.
            $table->boolean('last_sync_failed')->default(false);
        });

        // Preserve failure evidence from versions that only had sync_status.
        DB::table('bank_accounts')->where('sync_status', 'failed')->update(['last_sync_failed' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropColumn('last_sync_failed');
        });
    }
};
