<?php

// "Earnings" (Faz 6). Voice: "you", short.
return [
    'title' => 'Earnings',
    'refund' => 'Refund',
    'refund_confirm' => 'The customer gets :amount back. The package balance closes and the file link stops working.',
    'refunded' => 'Refund done.',
    'refund_used' => 'A session from this package was just used, so no refund was made.',
    'figures' => [
        'month' => 'Earned this month',
        'awaiting' => 'On its way to your account',
        'paid_out_month' => 'Paid out this month',
        'paid_out_total' => 'Paid out in total',
    ],
    'fields' => [
        'date' => 'Date',
        'customer' => 'Customer',
        'offer' => 'Sold',
        'charged' => 'Charged',
        'commission' => 'Commission',
        'kept' => 'Yours',
        'status' => 'Status',
        'payout' => 'Payout',
        'month' => 'Month',
    ],
    'statuses' => [
        'pending' => 'Awaiting payment',
        'paid' => 'Paid',
        'failed' => 'Not paid',
        'expired' => 'Expired',
        'refunded' => 'Refunded',
        'partially_refunded' => 'Partly refunded',
        'refund_pending' => 'Refund in progress',
    ],
    'payouts' => [
        'none' => '—',
        'held' => 'On its way to your account',
        'approved' => 'Paid out',
        'refunded' => 'Refunded',
        'direct' => 'Went to your own account',
    ],
];
