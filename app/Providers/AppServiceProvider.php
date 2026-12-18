<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Rate limiters for the authentication endpoints (brute-force protection).
        // Defined here (not in routes/web.php) so they are registered even when
        // routes are cached (`php artisan route:cache` in production skips
        // loading the routes file).
        RateLimiter::for('login', function (Request $request) {
            // Key on the submitted username + client IP so an attacker cannot lock out
            // other accounts by spraying passwords, and so brute force against one
            // account does not open the door from another identity.
            $username = $request->input('username');
            $username = is_string($username) ? strtolower(trim($username)) : '';

            return [
                Limit::perMinute(5)->by('login:'.$username.'|'.$request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request) {
            return [
                Limit::perMinute(10)->by('register:'.$request->ip()),
            ];
        });

        // Rate limiter for the MCP endpoint. Keyed on the bearer token from
        // the Authorization header (hashed, never stored raw) plus the client
        // IP, so one agent cannot exhaust the allowance of another and
        // unauthenticated callers are limited per IP. Resolved from the header
        // directly so it does not depend on middleware ordering.
        RateLimiter::for('mcp', function (Request $request) {
            $header = (string) $request->header('Authorization', '');
            $plain = str_starts_with($header, 'Bearer ') ? trim(substr($header, strlen('Bearer '))) : '';
            $key = $plain !== '' ? 'mcp:token:'.hash('sha256', $plain) : 'mcp:ip:'.$request->ip();

            return [
                Limit::perMinute(60)->by($key.'|'.$request->ip()),
            ];
        });

        // Bank sync shells out to woob and hits external bank sites: throttle per user + IP.
        RateLimiter::for('bank-sync', function (Request $request) {
            return [
                Limit::perMinute(10)->by('bank-sync:'.($request->user()?->id ?? 'guest').'|'.$request->ip()),
            ];
        });
    }
}
