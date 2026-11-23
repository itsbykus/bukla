<?php

return [
    'label' => 'Randevu',
    'plural_label' => 'Randevular',
    'sections' => [
        'customer' => 'Kimin için',
    ],
    'fields' => [
        'meeting' => 'Görüşme',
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
        'payment' => 'Ödeme',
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
    'cancel_refund' => 'Müşteriye :amount iade edilir.',
    'refund_failed' => 'İade yapılamadı: :message. Randevu iptal edilmedi.',
    'cannot_cancel' => 'Bu randevu artık iptal edilemiyor. Sayfayı yenile.',
    'payment' => [
        'at_shop' => 'Salonda',
        'paid' => ':amount ödendi',
        'deposit_paid' => ':amount kapora ödendi',
        'refunded' => ':amount iade edildi',
        'pending' => 'Ödeme bekleniyor',
        'refund_pending' => 'İade işleniyor',
        'not_paid' => 'Ödenmedi',
        'package' => 'Paketten · :used/:total',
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
    'join' => 'Linki aç',
];
