<?php

return [

    'create' => [
        'title' => 'Add bank account',
        'back' => '← Profile',
        'heading' => 'Add Bank Account',
        'subtitle_before' => 'Connect a bank through',
        'subtitle_after' => '. Credentials are stored encrypted and only used to sync this account.',

        'connect_title' => '1. Connect to your bank',
        'backend' => 'woob backend (module)',
        'enter_manually' => 'enter manually',
        'select_module' => 'Select your bank\'s module…',
        'backend_placeholder' => 'e.g., cragr',
        'modules_help' => 'Choose from the woob modules installed on this server.',
        'modules_missing_help' => 'The installed woob modules could not be listed. Type the module name manually, e.g. cragr.',
        'login' => 'Login',
        'password' => 'Password',
        'website' => 'Regional branch',
        'select_option' => 'Select…',
        'module_options' => 'Module options',
        'options_require_credentials' => 'Module options require a login, password, or advanced options. Leave them empty to use the server\'s own woob configuration.',
        'credentials_help' => 'Leave login and password empty to use the server\'s own woob configuration. Module options become available when credentials are provided.',
        'sync_since' => 'Import transactions since (optional)',
        'sync_since_help' => 'Leave empty to import the whole available history. Older operations are ignored on every sync.',
        'advanced' => 'Advanced — extra module options',
        'extra_options' => 'Extra module options (optional)',
        'extra_options_placeholder' => 'key=value per line',
        'extra_options_help_before' => 'For modules needing more than login/password, e.g.',
        'extra_options_help_after' => '.',

        'accounts_title' => '2. Choose accounts to import',
        'accounts_help' => 'Verify the connection to load your accounts.',
        'check_connection' => 'Check connection',
        'accounts_before' => 'Click',
        'accounts_strong' => 'Check connection',
        'accounts_middle' => 'to verify the credentials and load your accounts as cards, or',
        'accounts_manual' => 'enter an id manually',
        'accounts_suffix' => '.',

        'imported_before' => 'Imported transactions arrive',
        'imported_strong' => 'uncategorized',
        'imported_after' => '. You can categorize them into a budget on the Transactions page.',
        'submit' => 'Add bank account',
    ],

    'edit' => [
        'title' => 'Rename bank account',
        'back' => '← Profile',
        'heading' => 'Rename Bank Account',
        'subtitle' => '“:name” (woob: :backend · account :id)',
        'label' => 'Label',
        'label_placeholder' => 'e.g., Everyday checking',
    ],

    /*
    | Strings used by public/js/bank-accounts.js, passed through data-*
    | attributes on the create view (the CSP forbids inline scripts).
    */
    'js' => [
        'backend_placeholder' => 'e.g., cragr',
        'account_id_placeholder' => 'e.g., 73941722595',
        'contacting' => 'Contacting your bank via woob…',
        'connection_failed' => 'Connection failed: ',
        'connection_ok' => 'Connection OK — :count account(s) found. Tick the one(s) to import.',
        'connection_ok_none' => 'Connection OK, but this backend returned no account — enter the id manually.',
        'enter_id_manually' => 'enter the id manually',
        'or' => 'or ',
        'instead' => ' instead.',
    ],

];
