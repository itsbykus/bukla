<?php

return [
    'label' => 'Hizmet',
    'plural_label' => 'Hizmetler',
    'minutes' => 'dk',
    'sections' => [
        'price_time' => 'Fiyat ve süre',
        'payment' => 'Ödeme',
        'package' => 'Paket',
    ],
    'types' => [
        'service' => 'Randevulu hizmet',
        'package' => 'Seans paketi',
        'digital' => 'Dijital dosya',
        'membership' => 'Üyelik',
    ],
    'fields' => [
        'name' => 'Hizmet adı',
        'category' => 'Kategori',
        'description' => 'Açıklama',
        'image' => 'Görsel',
        'price' => 'Fiyat',
        'compare_at_price' => 'İndirimsiz fiyat',
        'duration' => 'Süre',
        'buffer' => 'Sonrasında ara',
        'location' => 'Yer',
        'staff' => 'Hizmeti verenler',
        'is_active' => 'Satışta',
        'sort' => 'Sıra',
        'payment_mode' => 'Müşteri ne zaman ödesin?',
        'deposit_type' => 'Kapora',
        'deposit_amount' => 'Kapora tutarı',
        'deposit_percent' => 'Fiyatın yüzde kaçı',
        'type' => 'Ne satıyorsun?',
        'session_count' => 'Seans sayısı',
        'validity_days' => 'Geçerlilik',
        'package_services' => 'Hangi hizmetlerde kullanılır?',
    ],
    'payment_modes' => [
        'unpaid' => 'Salonda ödesin',
        'deposit' => 'Kapora alınsın',
        'full' => 'Randevuyu alırken tamamını ödesin',
    ],
    'deposit_types' => [
        'amount' => 'Sabit tutar',
        'percent' => 'Yüzde',
    ],
    'help' => [
        'enable_payments' => 'Kapora ya da tam ödeme almak için önce Ayarlar → Ödeme alma bilgilerini gir.',
        'enable_sales' => 'Paket ve dijital dosya online ödemeyle satılır. Önce Ayarlar → Ödeme alma bilgilerini gir.',
    ],
    'locations' => [
        'in_person' => 'Yüz yüze',
        'online' => 'Online',
        'both' => 'Yüz yüze veya online',
    ],
    'validation' => [
        'price' => 'Örnek: 350 veya 350,50',
        'deposit_amount' => 'Kapora en az ₺1 olmalı ve fiyattan az olmalı.',
        'min_charge' => 'Online ödemede fiyat en az ₺1 olmalı.',
    ],
];
