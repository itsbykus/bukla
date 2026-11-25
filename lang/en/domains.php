<?php

return [
    'title' => 'Domain',
    'fields' => ['domain' => 'Your domain'],
    'help' => ['domain' => 'Enter the domain you bought, for example mysalon.com or booking.mysalon.com.'],
    'save' => 'Save',
    'saved' => 'Your domain was saved. Now add the two records below where you bought the domain.',
    'verify' => 'Check',
    'verified' => 'Your domain is verified. Your page opens at this address within a few minutes.',
    'not_verified' => 'The record isn\'t visible yet. If you added it, try again in a few minutes (sometimes a few hours).',
    'remove' => 'Remove the domain',
    'state' => [
        'pending' => 'Awaiting verification',
        'verified' => ':domain is verified',
    ],
    'steps' => [
        'txt' => '1. Add a TXT record (it shows the domain is yours)',
        'name' => 'Name',
        'value' => 'Value',
        'cname' => '2. Add a CNAME record for :domain, target:',
        'wait' => 'Once both records are added, press "Check".',
    ],
    'errors' => [
        'invalid' => 'Enter a valid domain (for example mysalon.com). Bukla addresses can\'t be used here.',
        'taken' => 'This domain is linked to another business.',
    ],
];
