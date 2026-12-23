<?php

return [

    'title' => 'Dashboard',
    'subtitle' => 'Your envelope balances and recorded activity for :month.',
    'create_budget' => 'Create budget',
    'add_transaction' => 'Add transaction',

    'month_nav' => [
        'label' => 'Dashboard month',
        'input_label' => 'Dashboard month',
    ],

    'alert' => [
        'title' => 'Alert:',
        'text' => 'The envelope goes negative for the following budget(s). Resolve each one by adding a transfer.',
        'resolve' => 'Resolve',
    ],

    'empty' => [
        'title' => 'Welcome to your budget dashboard',
        'text' => 'Start by creating an envelope. Then add its monthly budgeted amount and categorize transactions to see your balance here.',
        'cta' => 'Create your first budget',
    ],

    'summary' => [
        'label' => 'Monthly summary',
        'envelope' => 'Total envelope balance',
        'budgeted' => 'Budgeted this month',
        'spent' => 'Spent (net) this month',
    ],

    'envelope_chart' => [
        'title' => 'Envelope balances',
        'help' => 'Signed balances by budget. Negative values appear on the other side of zero.',
        'canvas_label' => 'Signed envelope balances by budget for :month. A data table follows.',
        'canvas_fallback' => 'See the envelope data table below.',
        'table_toggle' => 'View envelope data table',
        'table_caption' => 'Envelope balances for :month',
        'dataset_label' => 'Envelope balance',
    ],

    'cashflow_chart' => [
        'title' => 'Cash flow · :month',
        'help' => 'Recorded budgeted vs spent (net) amounts for the same selected month.',
        'canvas_label' => 'Budgeted versus spent net amounts by budget for :month. A data table follows.',
        'canvas_fallback' => 'See the cash flow data table below.',
        'table_toggle' => 'View cash flow data table',
        'table_caption' => 'Budgeted and spent net amounts for :month',
        'budgeted_label' => 'Budgeted',
        'spent_label' => 'Spent (net)',
    ],

    'table' => [
        'budget' => 'Budget',
        'balance' => 'Balance',
        'budgeted' => 'Budgeted',
        'spent' => 'Spent (net)',
    ],

    'budgets' => [
        'title' => 'Your budgets',
        'view_label' => 'View :name for :month',
        'envelope' => 'Envelope balance',
        'overall' => 'overall',
    ],

];
