<?php

// Settings → "Payouts" (iyzico sub-merchant).
return [
    'group' => 'Settings',
    'title' => 'Payouts',
    'save' => 'Save and submit',
    'saved' => 'Your details were saved. You can take payments now.',
    'status' => [
        'draft' => 'Enter your details to take deposits or full payments. Your money is paid out to this IBAN after the booking.',
        'active' => 'You\'re ready to take payments.',
        'rejected' => 'Your details were rejected: :reason',
    ],
    'types' => [
        'personal' => 'Individual (no company)',
        'private_company' => 'Sole proprietorship',
        'limited_company' => 'Limited or joint-stock company',
    ],
    'fields' => [
        'type' => 'Seller type',
        'contact_name' => 'First name',
        'contact_surname' => 'Last name',
        'email' => 'E-mail',
        'gsm_number' => 'Mobile phone',
        'address' => 'Address',
        'identity_number' => 'Turkish ID number',
        'iban' => 'IBAN',
        'legal_company_title' => 'Company name',
        'tax_office' => 'Tax office',
        'tax_number' => 'Tax number',
    ],
    'help' => [
        'identity_number' => 'The payment institution iyzico needs it to verify your identity. It isn\'t shared with anyone.',
    ],
    'validation' => [
        'tckn' => 'Check the Turkish ID number.',
        'vkn' => 'Check the tax number. It must have 10 digits.',
        'iban' => 'Check the IBAN. It must be 26 characters starting with TR.',
        'phone' => 'Check your phone number. Example: 0532 123 45 67',
    ],
    'admin' => [
        'label' => 'Seller approval',
        'plural_label' => 'Seller approvals',
        'tenant' => 'Business',
        'type' => 'Type',
        'status' => 'Status',
        'reason' => 'Reason',
        'registered_at' => 'Registered',
        'statuses' => [
            'draft' => 'Not submitted',
            'active' => 'Active',
            'rejected' => 'Rejected',
        ],
    ],
];
