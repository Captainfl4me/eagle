<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | woob (bank account sync)
    |--------------------------------------------------------------------------
    |
    | The app shells out to the woob CLI to sync bank accounts. Woob must be
    | available in the runtime environment (included in the official Docker
    | image; pip install woob / apt install weboob elsewhere). Credentials
    | stay encrypted in the database.
    |
    */
    'woob' => [
        // "boobank" for the classic per-app binaries; use "woob" (or a path to it)
        // for the unified woob 3.x CLI, where bank commands live under "woob bank"
        // (auto-detected from the binary name unless WOOB_APP overrides it).
        'binary' => env('WOOB_BINARY', 'boobank'),
        'app' => env('WOOB_APP'),
        // Hard per-process timeout. Slow modules need ~0.7s per fetched
        // operation, so 200 operations can take ~3min on them.
        'timeout' => (int) env('WOOB_TIMEOUT', 480),
        // Lease for the shared web/CLI account claim. Keep this above WOOB_TIMEOUT,
        // the 540s job timeout, and DB_QUEUE_RETRY_AFTER (default 600s) so recovery
        // cannot race a live attempt or the queue's abandoned-job cleanup.
        'claim_ttl' => (int) env('WOOB_CLAIM_TTL', 660),
        'max_output' => (int) env('WOOB_MAX_OUTPUT', 5 * 1024 * 1024),
        // Hard cap on operations checked/imported per sync (newest first). One
        // extra operation is requested to distinguish truncation from a history
        // ending exactly at the cap. Reaching the cap marks the sync incomplete;
        // raise it and retry. The known streak usually stops mature accounts sooner.
        // 0 = unlimited.
        'max_operations' => (int) env('WOOB_MAX_OPERATIONS', 200),
        // Stop after this many consecutive known/old operations. New operations
        // reset the streak; invalid operations also reset it. 0 disables early
        // stopping (the hard cap still applies). Failed/capped/interrupted-sync
        // retries disable it automatically so the missing older tail can be filled.
        'known_streak' => (int) env('WOOB_KNOWN_STREAK', 10),
    ],

];
