<?php

return [

    'title' => 'Privacy policy',
    'heading' => 'Privacy policy',
    'intro' => ':app is designed with privacy as a core principle. This page explains how your data is handled.',

    'self_hosted_title' => 'Self-hosted by design',
    'self_hosted_text' => ':app is a self-hosted application. Your instance runs on your own infrastructure and all your data is stored locally on your server. The editor does not operate any server, collects no telemetry, and has no access to your data.',

    'data_title' => 'Data stored on your instance',
    'data_text' => 'Your instance stores the following data in its local database:',
    'data_items' => [
        'account' => 'Account information (username, hashed password)',
        'budgets' => 'Budgets, monthly amounts, and reallocations',
        'transactions' => 'Transactions and categories',
        'bank' => 'Bank account credentials and synced transactions (only if you enable bank sync)',
    ],

    'third_party_title' => 'Third-party services',
    'third_party_text' => 'No data is sent to any third party by default. If you enable the optional bank sync feature, your instance connects directly to your bank using woob to retrieve your transactions. This connection happens from your server to your bank — no intermediary server is involved.',

    'cookies_title' => 'Cookies',
    'cookies_text' => ':app only uses a session cookie, strictly necessary for authentication. No tracking or advertising cookies are used.',

    'rights_title' => 'Your rights',
    'rights_text' => 'Since you host your own instance, you have full control over your data. You can export or delete it at any time by managing your instance directly. For any question, contact the editor at :email.',

];
