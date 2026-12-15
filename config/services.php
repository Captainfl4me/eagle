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
    | The app shells out to the woob "boobank" CLI to sync bank accounts.
    | Requires woob installed on the host (pip install woob / apt install
    | weboob) — modules only, credentials stay encrypted in the database.
    |
    */
    'woob' => [
        // "boobank" for the classic per-app binaries; use "woob" (or a path to it)
        // for the unified woob 3.x CLI, where bank commands live under "woob bank"
        // (auto-detected from the binary name unless WOOB_APP overrides it).
        'binary' => env('WOOB_BINARY', 'boobank'),
        'app' => env('WOOB_APP'),
        'timeout' => (int) env('WOOB_TIMEOUT', 60),
        'max_output' => (int) env('WOOB_MAX_OUTPUT', 5 * 1024 * 1024),
        // Max operations fetched per sync (0 = unlimited, the default: woob caps
        // listings at 10 results by default, which would silently truncate history).
        'max_operations' => (int) env('WOOB_MAX_OPERATIONS', 0),
    ],

];
