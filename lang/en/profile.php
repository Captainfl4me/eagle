<?php

return [

    'title' => 'Profile',

    'account' => [
        'title' => 'Account settings',
        'help' => 'Change your password or end this session.',
        'current_password' => 'Current password',
        'new_password' => 'New password',
        'confirm_password' => 'Confirm new password',
        'update' => 'Update Password',
        'logout' => 'Log out',
    ],

    'bank_accounts' => [
        'title' => 'Bank accounts',
        'help' => 'Sync transactions automatically or add them manually.',
        'add' => 'Add bank',
        'sync_stale' => 'previous sync was interrupted · sync again',
        'syncing' => 'Syncing…',
        'queued' => 'queued…',
        'synced' => 'synced :date',
        'sync_failed' => 'sync failed',
        'never_synced' => 'Never synced',
        'rename' => 'Rename',
        'sync_now' => 'Sync now',
        'remove_confirm' => 'Remove this bank account? Synced transactions are kept.',
        'remove' => 'Remove',
        'empty' => 'No bank accounts yet.',
        'empty_add_one' => 'Add one',
        'empty_middle' => 'to sync transactions automatically, or keep adding',
        'empty_manual' => 'manual transactions',
    ],

    'mcp' => [
        'title' => 'MCP access (AI agents)',
        'help_before' => 'Connect an AI agent through',
        'help_after' => 'with a bearer token. Read-only tokens can list budgets, computed realized amounts, transactions, reallocations, bank account status and category rules. Full-control tokens can also manage them and sync existing bank accounts. Bank credentials are never exposed through MCP.',
        'copy_now' => 'Copy this token now — it will not be shown again:',
        'example_config' => 'Example agent configuration:',
        'token_name' => 'Token name',
        'token_name_placeholder' => 'e.g. My agent',
        'permission' => 'Permission',
        'read_only' => 'Read-only',
        'full_control' => 'Full control',
        'create' => 'Create token',
        'your_tokens' => 'Your tokens',
        'no_tokens' => 'No MCP tokens yet.',
        'created' => 'Created :date',
        'last_used' => '· Last used :date',
        'never_used' => '· Never used',
        'revoke_confirm' => 'Revoke this MCP token?',
        'revoke' => 'Revoke',
        'scope_read' => 'read',
        'scope_full' => 'full',
    ],

];
