<?php

return [
    'label' => 'Paket',
    'plural_label' => 'Paketler',
    'sections' => [
        'general' => 'Genel',
        'pricing' => 'Fiyat ve kesinti (KDV dahil)',
        'limits' => 'Limitler',
        'features' => 'Özellikler',
    ],
    'fields' => [
        'code' => 'Kod',
        'name_tr' => 'Ad (Türkçe)',
        'name_en' => 'Ad (İngilizce)',
        'monthly_price' => 'Aylık ücret',
        'yearly_price' => 'Yıllık ücret',
        'commission_percent' => 'Kesinti',
        'own_provider_commission_percent' => 'Kendi ödeme altyapısıyla kesinti',
        'staff_limit' => 'Personel limiti',
        'platform_whatsapp_monthly_limit' => 'Platform WhatsApp mesajı / ay',
        'unlimited_help' => 'Boş bırakılırsa sınırsız.',
        'unlimited' => 'Sınırsız',
    ],
    'validation' => [
        'decimal' => 'Örnek: 349 veya 349,90',
        'max_percent' => 'En fazla %100 olabilir.',
    ],
];
