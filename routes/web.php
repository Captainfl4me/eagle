<?php

use App\Http\Controllers\BudgetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\McpController;
use App\Http\Controllers\McpTokenController;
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
    return auth()->check() ? app(DashboardController::class)->index() : view('welcome');
});

// Authentication routes
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

// Registration routes
Route::get('/register', [RegisterController::class, 'create'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');

// Built-in MCP server endpoint. Authenticates with a per-user bearer token
// (mcp.token middleware), not with the browser session; CSRF-exempt because
// MCP clients cannot send a CSRF token (see bootstrap/app.php).
Route::post('/mcp', [McpController::class, 'handle'])
    ->middleware(['mcp.token', 'throttle:mcp'])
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
});
