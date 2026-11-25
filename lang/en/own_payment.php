<?php

return [
    'title' => 'My own iyzico account',
    'fields' => [
        'api_key' => 'API key',
        'secret_key' => 'Secret key',
    ],
    'status' => [
        'none' => 'Payments are taken through Bukla. Connect your own iyzico merchant account and money goes straight to your account with no commission. You\'ll find the keys in the iyzico panel under Settings → Company Settings.',
        'connected' => 'Your own iyzico account is connected (API key ending :last4). New payments go straight to your account with no commission.',
    ],
    'save' => 'Save and verify',
    'saved' => 'Your keys are verified. New payments will go to your own account.',
    'remove' => 'Remove the connection',
    'remove_help' => 'New payments are taken through Bukla again. Refunds of payments taken with this account still go through this account.',
    'errors' => [
        'invalid' => 'The keys couldn\'t be verified. Make sure you copied the live keys from the iyzico panel.',
        'seller' => 'First enter your address and phone on My page. They appear as the seller details in the contract the customer accepts.',
    ],
];
