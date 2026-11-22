<?php

return [
    'label' => 'Randevu',
    'plural_label' => 'Randevular',
    'sections' => [
        'customer' => 'Kimin için',
    ],
    'fields' => [
        'offer' => 'Hizmet',
        'staff' => 'Kimde',
        'anyone' => 'Farketmez',
        'date' => 'Gün',
        'time' => 'Saat',
        'location' => 'Yer',
        'customer_name' => 'Ad soyad',
        'customer_phone' => 'Telefon',
        'when' => 'Tarih',
        'customer' => 'Kişi',
        'status' => 'Durum',
    ],
    'statuses' => [
        'pending_payment' => 'Ödeme bekliyor',
        'confirmed' => 'Onaylandı',
        'completed' => 'Tamamlandı',
        'no_show' => 'Gelmedi',
        'cancelled' => 'İptal edildi',
    ],
    'filters' => [
        'upcoming' => 'Bugün ve sonrası',
    ],
    'actions' => [
        'create' => 'Randevu ekle',
        'cancel' => 'İptal et',
        'no_show' => 'Gelmedi',
        'complete' => 'Tamamlandı',
    ],
    'validation' => [
        'time_taken' => 'Bu saat dolu. Başka bir saat seç.',
        'phone' => 'Telefon numarasını kontrol et. Örnek: 0532 123 45 67',
    ],
];
