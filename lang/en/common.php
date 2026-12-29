<?php

return [

    /*
    | Shared strings: navigation, common buttons and labels, date formats.
    */

    'skip_to_content' => 'Skip to main content',

    'nav' => [
        'label' => 'Main navigation',
        'dashboard' => 'Dashboard',
        'budgets' => 'Budgets',
        'transactions' => 'Transactions',
        'planned' => 'Planned',
        'profile' => 'Profile',
        'login' => 'Log in',
        'register' => 'Register',
    ],

    'language' => [
        'label' => 'Display language',
        'switch_to' => 'Switch language to :language',
        'en' => 'English',
        'fr' => 'Français',
    ],

    'footer' => [
        'nav_label' => 'Legal navigation',
        'about' => 'About',
        'legal' => 'Legal notices',
        'privacy' => 'Privacy',
    ],

    'actions' => [
        'save' => 'Save',
        'save_changes' => 'Save changes',
        'cancel' => 'Cancel',
        'delete' => 'Delete',
        'edit' => 'Edit',
        'go' => 'Go',
        'filter' => 'Filter',
        'back_to_home' => '← Back to home',
        'previous_month' => 'Previous month',
        'next_month' => 'Next month',
    ],

    'labels' => [
        'budget' => 'Budget',
        'budget_category' => 'Budget (category)',
        'all_budgets' => 'All budgets',
        'description' => 'Description',
        'date' => 'Date',
        'uncategorized' => 'Uncategorized',
        'optional' => '(optional)',
        'select_budget' => 'Select a budget',
    ],

    'misc' => [
        'lent' => 'Lent',
        'borrowed' => 'Borrowed',
        'in' => 'In',
        'out' => 'Out',
        'synced' => 'synced',
    ],

    /*
    | Date format patterns for translatedFormat(). Month-year patterns are
    | identical in every locale; full dates differ (e.g. "Jan 5, 2025" vs
    | "5 janv. 2025"). ISO formats (Y-m-d, Y-m) stay in the views.
    */
    'date_format' => 'M j, Y',
    'date_time_format' => 'M j, Y H:i',

];
