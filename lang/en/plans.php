<?php

return [
    'label' => 'Plan',
    'plural_label' => 'Plans',
    'sections' => [
        'general' => 'General',
        'pricing' => 'Price and commission (VAT included)',
        'limits' => 'Limits',
        'features' => 'Features',
    ],
    'fields' => [
        'code' => 'Code',
        'name_tr' => 'Name (Turkish)',
        'name_en' => 'Name (English)',
        'monthly_price' => 'Monthly price',
        'yearly_price' => 'Yearly price',
        'commission_percent' => 'Commission',
        'own_provider_commission_percent' => 'Commission with own payment provider',
        'staff_limit' => 'Staff limit',
        'platform_whatsapp_monthly_limit' => 'Platform WhatsApp messages / month',
        'unlimited_help' => 'Leave empty for unlimited.',
        'unlimited' => 'Unlimited',
    ],
    'validation' => [
        'decimal' => 'Example: 349 or 349.90',
        'max_percent' => 'Can be 100% at most.',
    ],
];
