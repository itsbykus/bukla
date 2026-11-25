<?php

return [
    'label' => 'Booking',
    'plural_label' => 'Bookings',
    'sections' => [
        'customer' => 'Who it\'s for',
    ],
    'fields' => [
        'meeting' => 'Meeting',
        'offer' => 'Service',
        'staff' => 'With',
        'anyone' => 'Anyone',
        'date' => 'Day',
        'time' => 'Time',
        'location' => 'Where',
        'customer_name' => 'Full name',
        'customer_phone' => 'Phone',
        'when' => 'Date',
        'customer' => 'Person',
        'status' => 'Status',
        'payment' => 'Payment',
    ],
    'statuses' => [
        'pending_payment' => 'Awaiting payment',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'no_show' => 'No-show',
        'cancelled' => 'Cancelled',
    ],
    'filters' => [
        'upcoming' => 'Today and later',
    ],
    'cancel_refund' => 'The customer gets :amount back.',
    'refund_failed' => 'The refund failed: :message. The booking wasn\'t cancelled.',
    'cannot_cancel' => 'This booking can no longer be cancelled. Refresh the page.',
    'payment' => [
        'at_shop' => 'At the venue',
        'paid' => ':amount paid',
        'deposit_paid' => ':amount deposit paid',
        'refunded' => ':amount refunded',
        'pending' => 'Awaiting payment',
        'refund_pending' => 'Refund in progress',
        'not_paid' => 'Not paid',
        'package' => 'From package · :used/:total',
    ],
    'actions' => [
        'create' => 'Add a booking',
        'cancel' => 'Cancel',
        'no_show' => 'No-show',
        'complete' => 'Completed',
    ],
    'validation' => [
        'time_taken' => 'This time is taken. Pick another time.',
        'phone' => 'Check the phone number. Example: 0532 123 45 67',
    ],
    'join' => 'Open the link',
];
