<?php

// Platform billing ("Paketim"). Voice: docs/brand/MARKA-KITABI.md.
return [
    'title' => 'Paketim',
    'choose' => 'Paketini seç',
    'invoice' => 'Fatura bilgileri',
    'subscribe' => 'Ödemeye geç',
    'changed' => 'Paketin değişti.',
    'two_months_free' => '2 ay bedava',
    'price_line' => ':monthly / ay · :yearly / yıl',
    'cancel_note' => 'Paketin :date tarihine kadar açık kalır, sonra Başlangıç paketine geçersin. Verilerin silinmez.',
    'intervals' => [
        'monthly' => 'aylık',
        'yearly' => 'yıllık',
    ],
    'interval_options' => [
        'monthly' => 'Aylık öde',
        'yearly' => 'Yıllık öde',
    ],
    'fields' => [
        'plan' => 'Paket',
        'interval' => 'Ödeme sıklığı',
        'city' => 'Şehir',
        'identity_number' => 'TC kimlik ya da vergi numarası',
    ],
    'help' => [
        'identity_number' => 'Faturan için. Boş bırakabilirsin.',
    ],
    'validation' => [
        'identity_number' => 'TC kimlik ya da vergi numarasını kontrol et.',
    ],
    'status' => [
        'free' => 'Şu an :plan paketindesin.',
        'active' => ':plan · :interval · :date tarihinde yenilenir.',
        'past_due' => 'Paket ücretin alınamadı. :days gün içinde düzelmezse Başlangıç paketine geçersin. Kartını değiştirebilirsin.',
        'cancelled' => 'Aboneliğin iptal edildi. Paketin :date tarihine kadar açık.',
    ],
    'actions' => [
        'change_plan' => 'Paketi değiştir',
        'update_card' => 'Kartı değiştir',
        'cancel' => 'Aboneliği iptal et',
    ],
    'errors' => [
        'already_subscribed' => 'Zaten bir aboneliğin var. Paketi değiştirmek için "Paketi değiştir"i kullan.',
        'provider' => 'Ödeme sistemi şu an yanıt vermiyor: :message',
    ],
];
