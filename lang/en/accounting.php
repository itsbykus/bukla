<?php

// Bookkeeping (Faz 6). Voice: "you", short.
return [
    'entry' => 'Income/expense entry',
    'entries' => 'Income and expenses',
    'types' => [
        'income' => 'Income',
        'expense' => 'Expense',
    ],
    'categories' => [
        'sales' => 'Online sales',
        'service' => 'Service (at the venue)',
        'product' => 'Product sales',
        'other_income' => 'Other income',
        'platform_fee' => 'Bukla commission',
        'rent' => 'Rent',
        'supplies' => 'Supplies',
        'salary' => 'Salaries',
        'tax' => 'Tax',
        'marketing' => 'Advertising',
        'other_expense' => 'Other expense',
    ],
    'sources' => [
        'auto' => 'Automatic',
        'manual' => 'Entered by you',
    ],
    'fields' => [
        'date' => 'Date',
        'type' => 'Type',
        'category' => 'Category',
        'amount' => 'Amount',
        'description' => 'Description',
        'source' => 'Source',
    ],
    'report' => [
        'title' => 'Monthly report',
        'pick_month' => 'Pick a month',
        'excel' => 'Download Excel',
        'print' => 'Print / PDF',
        'period' => 'Period: :month',
        'income' => 'Income',
        'expense' => 'Expenses',
        'net' => 'Net',
        'by_category' => 'By category',
        'empty' => 'No entries this month.',
    ],
    'export' => [
        'date' => 'Date',
        'type' => 'Type',
        'category' => 'Category',
        'description' => 'Description',
        'amount' => 'Amount (TRY)',
        'net' => 'Net',
    ],
];
