<?php

return [

    'index' => [
        'title' => 'My budgets',
        'heading' => 'My Budgets',
        'subtitle' => 'Review balances and open a budget to manage its monthly activity.',
        'create' => 'Create Budget',
        'empty_title' => 'No budgets yet',
        'empty_text' => 'Create your first envelope to start planning monthly spending.',
        'empty_cta' => 'Create your first budget',
        'view_label' => 'View budget :name',
        'envelope' => 'Envelope balance',
        'started' => 'Started :month',
    ],

    'create' => [
        'title' => 'Create budget',
        'back' => '← Back to budgets',
        'heading' => 'Create New Budget',
        'subtitle' => 'Set up an envelope and its starting balance.',
        'name' => 'Budget name',
        'name_placeholder' => 'e.g., Monthly Groceries',
        'start_month' => 'Starting month',
        'start_amount' => 'Starting amount (:currency)',
        'amount_placeholder' => 'e.g., 500.00',
        'submit' => 'Create Budget',
    ],

    'show' => [
        'back' => '← Back to budgets',
        'started' => 'Started :month',
        'view_transactions' => 'View transactions',

        'alert' => [
            'title' => 'Alert: envelope negative',
            'text' => 'The cumulative envelope goes negative in: :months.',
            'resolve' => 'Resolve with a transfer',
        ],

        'summary' => [
            'label' => 'Budget summary',
            'start_amount' => 'Start amount',
            'envelope' => 'Envelope balance',
            'budgeted' => 'Budgeted',
            'spent' => 'Spent (net)',
        ],

        'month_nav' => [
            'title' => 'Choose a month',
            'previous_label' => 'Previous month, :month',
            'next_label' => 'Next month, :month',
            'month' => 'Month',
        ],

        'details' => [
            'title' => 'Month details',
            'budgeted_amount' => 'Budgeted amount (:currency)',
            'spent' => 'Spent (net)',
            'spent_help' => 'Computed from the transactions categorized into this budget (debits minus credits).',
            'categorize_link' => 'Categorize transactions',
            'spent_help_unset_before' => 'Computed from this month\'s categorized transactions, but',
            'not_counted' => 'not counted in the total above',
            'spent_help_unset_after' => 'yet: save this month below to create its record and include it.',
            'save' => 'Save Month',
        ],

        'transfer' => [
            'title' => 'Transfer money',
            'help' => 'Move money into this budget from another budget for :month.',
            'recipient' => 'Recipient budget',
            'source' => 'Source budget',
            'source_placeholder' => 'Select a budget to transfer from…',
            'source_option' => ':name — net :amount',
            'month' => 'Month',
            'amount' => 'Amount (:currency)',
            'submit' => 'Add Transfer',
        ],

        'transfers' => [
            'title' => 'Transfers · :month',
            'view_all' => 'View all transfers',
            'empty' => 'No transfers for this month.',
            'delete_confirm' => 'Delete this transfer?',
            'amount' => 'Transfer amount',
        ],

        'advanced' => [
            'title' => 'Advanced settings',
            'from_month' => 'From month',
            'to_month' => 'To month',
            'budgeted_amount' => 'Budgeted amount',
            'help' => 'Sets the budgeted amount on every month of the range.',
            'submit' => 'Apply to month range',
        ],

        'danger' => [
            'title' => 'Danger zone',
            'heading' => 'Delete this budget',
            'help' => 'This permanently deletes the budget and all its data.',
            'confirm' => 'Are you sure you want to delete this budget and all its data?',
            'submit' => 'Delete Budget',
        ],
    ],

];
