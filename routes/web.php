<?php

use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CategoryRuleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\McpController;
use App\Http\Controllers\McpTokenController;
use App\Http\Controllers\PlannedTransactionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReallocationController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

// NOTE: the RateLimiter::for('login'/'register') definitions live in
// AppServiceProvider::boot() — with `php artisan route:cache` (used in the
// production image) routes/web.php is not loaded, so defining them here
// would leave the named limiters undefined and throttle:login/register dead.

Route::get('/', function () {
    // Show dashboard for authenticated users, otherwise the welcome page
    return auth()->check() ? app(DashboardController::class)->index(request()) : view('welcome');
});

// Authentication routes
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

// Registration routes
Route::get('/register', [RegisterController::class, 'create'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');

// Display language switch (stores the choice in the session, then redirects
// back to a local path). Available to guests and authenticated users alike.
Route::get('/locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

// Public informational pages (about, legal notices, privacy policy).
Route::get('/about', fn () => view('about'))->name('about');
Route::get('/legal', fn () => view('legal'))->name('legal');
Route::get('/privacy', fn () => view('privacy'))->name('privacy');

// Built-in MCP server endpoint. Authenticates with a per-user bearer token
// (mcp.token middleware), not with the browser session; CSRF-exempt because
// MCP clients cannot send a CSRF token (see bootstrap/app.php).
Route::post('/mcp', [McpController::class, 'handle'])
    ->middleware(['throttle:mcp', 'mcp.token'])
    ->name('mcp');

// Profile routes (protected by auth middleware)
Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/logout', [ProfileController::class, 'logout'])->name('logout');

    // MCP token management (connect an AI agent to the account)
    Route::post('/profile/mcp-tokens', [McpTokenController::class, 'store'])->name('mcp.tokens.store');
    Route::patch('/profile/mcp-tokens/{id}', [McpTokenController::class, 'update'])->name('mcp.tokens.update');
    Route::delete('/profile/mcp-tokens/{id}', [McpTokenController::class, 'destroy'])->name('mcp.tokens.destroy');

    // Budget routes (protected by auth)
    Route::get('/budgets/create', [BudgetController::class, 'create'])->name('budgets.create');
    Route::post('/budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::get('/budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::get('/budgets/{id}', [BudgetController::class, 'show'])->name('budgets.show');
    Route::post('/budgets/{id}/month', [BudgetController::class, 'updateMonth'])->name('budgets.updateMonth');
    Route::post('/budgets/{id}/months-range', [BudgetController::class, 'updateMonthsRange'])->name('budgets.updateMonthsRange');
    Route::delete('/budgets/{id}', [BudgetController::class, 'destroy'])->name('budgets.destroy');

    // Reallocation routes (protected by auth)
    Route::get('/budgets/{budget}/reallocations', [ReallocationController::class, 'index'])->name('reallocations.index');
    Route::post('/budgets/{budget}/reallocations', [ReallocationController::class, 'store'])->name('reallocations.store');
    Route::patch('/budgets/{budget}/reallocations/{reallocation}', [ReallocationController::class, 'update'])->name('reallocations.update');
    Route::delete('/budgets/{budget}/reallocations/{reallocation}', [ReallocationController::class, 'destroy'])->name('reallocations.destroy');

    // Transaction routes (protected by auth)
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::post('/transactions', [TransactionController::class, 'store'])->name('transactions.store');
    Route::patch('/transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');

    Route::get('/planned-transactions', [PlannedTransactionController::class, 'index'])->name('planned-transactions.index');
    Route::post('/planned-transactions', [PlannedTransactionController::class, 'store'])->name('planned-transactions.store');
    Route::patch('/planned-transactions/{transaction}', [PlannedTransactionController::class, 'update'])->name('planned-transactions.update');
    Route::delete('/planned-transactions/{transaction}', [PlannedTransactionController::class, 'destroy'])->name('planned-transactions.destroy');
    Route::post('/planned-transactions/{transaction}/complete', [PlannedTransactionController::class, 'complete'])->name('planned-transactions.complete');
    Route::post('/planned-transactions/{transaction}/match', [PlannedTransactionController::class, 'matchTransaction'])->name('planned-transactions.match');
    Route::post('/planned-transactions/{transaction}/reopen', [PlannedTransactionController::class, 'reopen'])->name('planned-transactions.reopen');

    // Category rule routes (protected by auth): auto-categorization of synced
    // transactions by name, e.g. "super u" → Food. Managed from /category-rules.
    Route::get('/category-rules', [CategoryRuleController::class, 'index'])->name('category-rules.index');
    Route::post('/category-rules', [CategoryRuleController::class, 'store'])->name('category-rules.store');
    Route::post('/category-rules/apply', [CategoryRuleController::class, 'apply'])->name('category-rules.apply');
    Route::patch('/category-rules/{rule}', [CategoryRuleController::class, 'update'])->name('category-rules.update');
    Route::delete('/category-rules/{rule}', [CategoryRuleController::class, 'destroy'])->name('category-rules.destroy');

    // Bank account routes (protected by auth; the list lives on the profile page).
    // Sync + account listing are throttled: they shell out to woob and hit external bank sites.
    Route::get('/bank-accounts/statuses', [BankAccountController::class, 'statuses'])->name('bank-accounts.statuses');
    Route::get('/bank-accounts/create', [BankAccountController::class, 'create'])->name('bank-accounts.create');
    Route::post('/bank-accounts', [BankAccountController::class, 'store'])->name('bank-accounts.store');
    Route::post('/bank-accounts/accounts', [BankAccountController::class, 'accounts'])->name('bank-accounts.accounts')->middleware('throttle:bank-sync');
    Route::post('/bank-accounts/{id}/sync', [BankAccountController::class, 'sync'])->name('bank-accounts.sync')->middleware('throttle:bank-sync');
    Route::get('/bank-accounts/{id}/edit', [BankAccountController::class, 'edit'])->name('bank-accounts.edit');
    Route::patch('/bank-accounts/{id}', [BankAccountController::class, 'update'])->name('bank-accounts.update');
    Route::delete('/bank-accounts/{id}', [BankAccountController::class, 'destroy'])->name('bank-accounts.destroy');
});
