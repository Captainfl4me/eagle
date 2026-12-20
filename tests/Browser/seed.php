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

$user->bankAccounts()->create([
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
