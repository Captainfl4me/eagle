<?php

namespace App\Console\Commands;

use App\Models\BankAccount;
use App\Services\BankSyncService;
use Illuminate\Console\Command;

class BankSyncCommand extends Command
{
    protected $signature = 'bank:sync
                            {--account= : Only sync this bank account id}
                            {--user= : Only sync bank accounts of this user id}';

    protected $description = 'Sync bank accounts via woob (boobank) and import new transactions (idempotent)';

    public function handle(BankSyncService $service): int
    {
        $query = BankAccount::query()->orderBy('id');
        if ($account = $this->option('account')) {
            $query->where('id', $account);
        }
        if ($user = $this->option('user')) {
            $query->where('user_id', $user);
        }

        $accounts = $query->get();
        if ($accounts->isEmpty()) {
            $this->info('No bank accounts to sync.');

            return self::SUCCESS;
        }

        $failures = 0;
        foreach ($service->syncMany($accounts) as $entry) {
            $account = $entry['account'];
            if (isset($entry['error'])) {
                $failures++;
                $this->error("[#{$account->id}] {$account->name}: {$entry['error']}");
            } else {
                $r = $entry['result'];
                $this->info("[#{$account->id}] {$account->name}: imported {$r['imported']}, already known {$r['skipped']} (of {$r['total']}).");
            }
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
