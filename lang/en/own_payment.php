<?php

return [
    'title' => 'My own payment account',
    'fields' => [
        'provider' => 'Payment provider',
        'api_key' => 'API key',
        'secret_key' => 'Secret key',
        'merchant_id' => 'Merchant number',
        'merchant_key' => 'Merchant key (merchant_key)',
        'merchant_salt' => 'Merchant salt (merchant_salt)',
    ],
    'providers' => [
        'iyzico' => 'iyzico',
        'paytr' => 'PayTR',
    ],
    'help' => [
        'paytr_keys' => 'You\'ll find them in the PayTR store panel under Support & Setup → Integration Details.',
        'paytr_notification' => 'In the PayTR store panel, set Support & Setup → Settings → Notification URL to: :url',
    ],
    'status' => [
        'none' => 'Payments are taken through Bukla. Connect your own iyzico or PayTR account and money goes straight to your account with no commission. You\'ll find the keys in the iyzico panel under Settings → Company Settings, and in the PayTR panel under Support & Setup → Integration Details.',
        'connected' => 'Your own :provider account is connected (key ending :last4). New payments go straight to your account with no commission.',
    ],
    'save' => 'Save and verify',
    'saved' => 'Your keys are verified. New payments will go to your own account.',
    'remove' => 'Remove the connection',
    'remove_help' => 'New payments are taken through Bukla again. Refunds of payments taken with this account still go through this account.',
    'errors' => [
        'invalid' => 'The keys couldn\'t be verified. Make sure you copied the live keys from your payment provider\'s panel.',
        'seller' => 'First enter your address and phone on My page. They appear as the seller details in the contract the customer accepts.',
    ],
];
