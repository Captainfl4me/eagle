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

        // Rate limiter for the MCP endpoint. Each bearer token (hashed, never
        // stored raw) gets 60 requests/min per IP, with a 120 requests/min hard
        // cap per IP to cover anonymous callers and rotations of invalid tokens.
        RateLimiter::for('mcp', function (Request $request) {
            $header = (string) $request->header('Authorization', '');
            $plain = preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) ? $matches[1] : '';
            $key = $plain !== '' ? 'mcp:token:'.hash('sha256', $plain) : 'mcp:anonymous';

            return [
                Limit::perMinute(120)->by('mcp:ip:'.$request->ip()),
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
