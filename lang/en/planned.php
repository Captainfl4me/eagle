<?php

return [

    'title' => 'Planned transactions',
    'subtitle' => 'Plan future debits, credits and refunds, then confirm them when the money actually moves.',
    'view_actual' => 'View actual transactions',

    'note' => [
        'strong' => 'Pending means planned, not spent.',
        'text' => 'Pending movements stay out of realized totals. Confirm a movement manually or choose a suggested actual transaction when its planned date is overdue. Manual and bank-synced transactions can both be matched.',
    ],

    'empty_budgets' => [
        'title' => 'Create a budget first',
        'text' => 'Planned movements are categorized into one of your budgets.',
        'cta' => 'Create a budget',
    ],

    'add' => [
        'title' => 'Plan a movement',
        'help' => 'Add the expected date now. You can confirm the actual date later.',
    ],

    'filters' => [
        'label' => 'Filter planned transactions',
        'status' => 'Status',
        'all_statuses' => 'All statuses',
        'pending' => 'Pending',
        'completed' => 'Confirmed',
        'type' => 'Type',
        'all_types' => 'All types',
        'apply' => 'Apply filters',
        'reset_label' => 'Reset planned transaction filters',
        'reset' => 'Reset',
    ],

    'plan' => [
        'title' => 'Your plan',
        'shown' => ':count movement shown|:count movements shown',
        'empty_filtered' => 'No movements match these filters',
        'empty' => 'No planned movements yet',
        'empty_filtered_help' => 'Try another status, type or budget.',
        'empty_help' => 'Use the form to add your first future debit, credit or refund.',
        'reset_filters' => 'Reset filters',
        'needs_confirmation' => 'Needs confirmation',
        'pending_count' => ':count pending',
        'confirmed_title' => 'Confirmed movements',
        'confirmed_count' => ':count confirmed',
    ],

    'types' => [
        'debit' => 'Debit',
        'credit' => 'Credit',
        'refund' => 'Refund',
        'debit_description' => 'Money going out',
        'credit_description' => 'Money coming in',
        'refund_description' => 'Money returned',
    ],

    'status' => [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'overdue' => 'Overdue',
    ],

    'transaction' => [
        'movement' => ':type movement',
        'planned_date' => 'Planned date:',
        'actual_date' => 'Actual date:',
        'overdue_text' => 'The planned date has passed. Choose a suggested match below or confirm the movement manually.',
        'signed_amount' => 'Signed amount: ',

        'matched' => [
            'title' => 'Matched actual transaction',
            'fallback' => 'Actual transaction #:id',
            'help' => 'The linked actual transaction is included in monthly activity and realized totals once.',
        ],

        'matches' => [
            'title' => 'Suggested matches',
            'help' => 'Actual transactions with the same amount, category and direction, dated on or after the planned date. Both manual and bank-synced transactions are included.',
            'close_label' => 'Close with transaction: :description, :date',
            'fallback' => 'Actual transaction #:id',
            'fallback_short' => 'transaction #:id',
            'synced' => 'Synced',
            'manual' => 'Manual',
            'close' => 'Close the planned transaction with this actual transaction',
            'empty' => 'No available actual transaction matches these criteria yet.',
        ],

        'confirm' => [
            'title' => 'Confirm movement',
            'actual_date' => 'Actual date',
            'help' => 'Defaults to today. Use the date the money actually moved; this controls the monthly activity and realized totals.',
            'submit' => 'Confirm and include in totals',
        ],

        'reopen' => [
            'confirm_matched' => 'Move this movement back to pending? The matched actual transaction will remain in your activity.',
            'confirm' => 'Move this movement back to pending? It will be removed from realized totals.',
            'submit' => 'Move back to pending',
        ],

        'delete' => [
            'confirm_matched' => 'Delete this planned movement? The matched actual transaction will be kept.',
            'confirm_pending' => 'Delete this planned movement? This cannot be undone.',
            'confirm_confirmed' => 'Delete this confirmed movement and remove it from realized totals? This cannot be undone.',
        ],
    ],

    'form' => [
        'type_legend' => 'Movement type',
        'description_placeholder' => 'e.g. Rent, salary, or supplier refund',
        'amount' => 'Amount (:currency)',
        'planned_date' => 'Planned date',
        'planned_date_help' => 'Expected date; past dates are flagged as overdue.',
        'actual_date' => 'Actual date',
        'actual_date_matched_help' => 'This date comes from the matched actual transaction.',
        'actual_date_help' => 'Used for the monthly activity and realized budget totals.',
        'submit' => 'Add to plan',
    ],

];
