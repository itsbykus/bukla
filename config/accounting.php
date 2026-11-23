<?php

/*
 * Ön muhasebe categories (Faz 6). sales and platform_fee are written by the system only
 * (paid orders and their refunds); the rest are for the esnaf's own entries.
 */
return [
    'categories' => [
        'income' => ['sales', 'service', 'product', 'other_income'],
        'expense' => ['platform_fee', 'rent', 'supplies', 'salary', 'tax', 'marketing', 'other_expense'],
    ],
    'automatic' => ['sales', 'platform_fee'],
];
