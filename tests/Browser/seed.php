<?php

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Artisan::call('migrate:fresh', ['--force' => true]);

$user = User::create([
    'username' => 'browser',
    'password' => Hash::make('browser-password'),
]);

$bankAccount = $user->bankAccounts()->create([
    'name' => 'Checking',
    'backend' => 'cragr',
    'account_id' => 'browser-checking',
    'credentials' => ['login' => 'browser', 'password' => 'not-used'],
]);

$month = now()->startOfMonth();
$groceries = $user->budgets()->create([
    'name' => 'Groceries',
    'start_month' => $month,
    'start_amount' => 500,
]);
$rent = $user->budgets()->create([
    'name' => 'Rent',
    'start_month' => $month,
    'start_amount' => 1500,
]);

$groceries->months()->create(['month' => $month, 'budgeted_amount' => 400]);
$rent->months()->create(['month' => $month, 'budgeted_amount' => 1400]);

Transaction::create([
    'budget_id' => $groceries->id,
    'date' => now()->toDateString(),
    'amount' => 125.50,
    'description' => 'Weekly market',
]);
Transaction::create([
    'budget_id' => $rent->id,
    'date' => now()->toDateString(),
    'amount' => 1200,
    'description' => 'December rent',
]);

$futureDate = now()->addMonth()->startOfMonth()->addDays(14);
Transaction::create([
    'budget_id' => $rent->id,
    'date' => $futureDate,
    'planned_date' => $futureDate,
    'amount' => 800,
    'description' => 'Future insurance',
    'status' => Transaction::STATUS_PENDING,
    'transaction_type' => Transaction::TYPE_DEBIT,
    'is_credit' => false,
]);
Transaction::create([
    'budget_id' => $groceries->id,
    'date' => $futureDate->copy()->addDay(),
    'planned_date' => $futureDate->copy()->addDay(),
    'amount' => 45,
    'description' => 'Expected reimbursement',
    'status' => Transaction::STATUS_PENDING,
    'transaction_type' => Transaction::TYPE_REFUND,
    'is_credit' => true,
]);
Transaction::create([
    'budget_id' => $rent->id,
    'date' => now()->subDays(3),
    'planned_date' => now()->subDays(3),
    'amount' => 60,
    'description' => 'Overdue planned bill',
    'status' => Transaction::STATUS_PENDING,
    'transaction_type' => Transaction::TYPE_DEBIT,
    'is_credit' => false,
]);
$confirmedDate = now()->subMonth()->startOfMonth()->addDays(10);
Transaction::create([
    'budget_id' => $rent->id,
    'date' => now()->subDays(2),
    'amount' => 60,
    'description' => 'Overdue bill manual match',
]);
Transaction::create([
    'budget_id' => $rent->id,
    'bank_account_id' => $bankAccount->id,
    'external_id' => 'browser-overdue-bill',
    'date' => now()->subDay(),
    'amount' => 60,
    'description' => 'Overdue bill synced match',
]);
Transaction::create([
    'budget_id' => $rent->id,
    'date' => $confirmedDate,
    'planned_date' => $confirmedDate->copy()->subDays(2),
    'actual_date' => $confirmedDate,
    'amount' => 95,
    'description' => 'Previous confirmed bill',
    'status' => Transaction::STATUS_COMPLETED,
    'transaction_type' => Transaction::TYPE_DEBIT,
    'is_credit' => false,
]);
