<?php

return [

    'title' => 'Categorization rules',
    'back' => '← Back to transactions',
    'subtitle' => 'Synced transactions are auto-categorized using the first rule whose keyword appears in the transaction name, case-insensitive.',

    'empty_budgets' => [
        'title' => 'Create a budget first',
        'text' => 'Rules file transactions into one of your budgets.',
        'cta' => 'Create a budget',
    ],

    'add' => [
        'title' => 'Add a rule',
        'help' => 'Example: keyword “super u” → Food.',
        'pattern' => 'Keyword contained in the name',
        'submit' => 'Add rule',
    ],

    'list' => [
        'title' => 'Your rules',
        'empty' => 'No rules yet.',
        'delete_confirm' => 'Delete this rule? Existing transactions keep their category.',
        'pattern' => 'Keyword',
    ],

    'apply' => [
        'title' => 'Apply rules to existing transactions',
        'help' => 'Rules normally apply at import time. This action updates existing uncategorized synced transactions.',
        'submit' => 'Apply rules to existing uncategorized transactions',
    ],

];
