<?php

// KVKK (Turkish data protection law) data subject requests (spec §14).
return [
    'erased_name' => 'Deleted customer',
    'section' => 'Your data',
    'download' => 'Download my data',
    'erase' => 'Ask to delete my data',
    'erase_confirm' => 'Your request goes to :name and gets an answer within :days days at the latest. Once deleted, your booking history and the records on this page are gone. Your payment records and your contract consent (time and IP address) are kept for the legal period.',
    'erase_requested' => 'We received your deletion request. The business will answer within :days days at the latest.',
    'throttled' => 'Too many attempts. Try again in an hour.',
    'statuses' => [
        'open' => 'Waiting',
        'done' => 'Deleted',
        'rejected' => 'Rejected',
    ],
    'panel' => [
        'label' => 'KVKK request',
        'plural_label' => 'KVKK requests',
        'tenant' => 'Business',
        'customer' => 'Customer',
        'customer_id' => 'Customer no.',
        'requested_at' => 'Requested on',
        'due' => 'Due',
        'status' => 'Status',
        'reason' => 'Reason for rejection',
        'overdue' => 'Overdue',
        'erase' => 'Delete the data',
        'erase_customer' => 'Delete the customer (KVKK)',
        'erase_confirm' => 'The customer\'s name, phone, e-mail, notes and messages are deleted. Payment and accounting records stay with their amounts. This can\'t be undone.',
        'erased' => 'The customer\'s personal details were deleted.',
        'reject' => 'Reject',
        'notification_title' => 'New KVKK request',
        'notification_body' => ':name asked for their data to be deleted. Answer within :days days at the latest.',
    ],
    'export' => [
        'notes_hint' => 'For the content of notes the business keeps about you, contact the business.',
    ],
    'open_items' => [
        'future_appointments' => 'The customer has an upcoming booking. Cancel it first.',
        'active_package' => 'The customer has unused sessions or a running membership. Close or refund the package first.',
    ],
];
