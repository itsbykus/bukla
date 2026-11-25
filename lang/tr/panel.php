<?php

// Esnaf panel screens (Faz 6). Voice: "sen", short.
return [
    'profile' => [
        'locale' => 'Panel dili',
    ],
    'mfa' => [
        'payout_note' => 'Ödeme bilgilerini korumak için önce iki aşamalı doğrulamayı kur.',
    ],
    'register' => [
        'terms' => ':terms ve :dpa metinlerini okudum, kabul ediyorum. :notice metnini okudum.',
        'terms_required' => 'Devam etmek için kullanım şartlarını ve veri işleme sözleşmesini kabul et.',
    ],
    'calendar' => [
        'title' => 'Takvim',
        'previous' => 'Önceki gün',
        'next' => 'Sonraki gün',
        'today' => 'Bugün',
        'pick_day' => 'Gün seç',
        'time_off' => 'İzin',
        'no_staff' => 'Görebileceğin bir personel takvimi yok.',
    ],
    'today' => [
        'title' => 'Bugün',
        'your_page' => 'Sayfan',
        'copy' => 'Linki kopyala',
        'copied' => 'Kopyalandı',
        'download_qr' => "QR'ı indir",
        'flow' => 'Günün akışı',
        'recent_sales' => 'Son satışlar',
        'no_appointments' => 'Bugün randevun yok.',
        'no_sales' => 'Henüz satış yok.',
        'manage' => 'Yönet',
        'figures' => [
            'today' => 'Bugünkü randevu',
            'month' => 'Bu ay kazanç',
            'awaiting' => 'Hesaba geçecek',
            'no_show' => 'Gelmeme oranı',
        ],
    ],
    'setup' => [
        'title' => 'Hoş geldin, sayfanı kuralım',
        'steps' => ['service' => 'İlk hizmetin', 'hours' => 'Çalışma saatlerin'],
        'help' => [
            'service' => 'Müşterinin randevu alacağı ilk hizmeti yaz. Sonra istediğin kadar ekleyebilirsin.',
            'hours' => 'Hangi günler ve saatlerde randevu alıyorsun?',
            'live' => 'Sayfan yayında. Linkini paylaş, QR kodu dükkânına as.',
        ],
        'fields' => ['weekdays' => 'Günler', 'opens' => 'Açılış', 'closes' => 'Kapanış'],
        'next' => 'Devam',
        'back' => 'Geri',
        'finish' => 'Panele git',
    ],
    'notifications' => [
        'new_appointment' => 'Yeni randevu',
        'new_sale' => 'Yeni satış',
        'customer_wrote' => "Müşteri WhatsApp'tan yazdı",
        'view' => 'Görüntüle',
        // Filament's bell is already called "Bildirimleri aç"; these are about push on this device.
        'enable' => 'Bu cihazda bildirimleri aç',
        'disable' => 'Bu cihazda bildirimleri kapat',
        'push' => [
            'enabled' => 'Bildirimler açık. Yeni randevu ve satışlar bu cihaza gelecek.',
            'disabled' => 'Bu cihazda bildirimler kapatıldı.',
            'denied' => 'Bildirim izni verilmedi. Tarayıcı ayarlarından izin verebilirsin.',
            'unsupported' => 'Bu tarayıcı bildirimleri desteklemiyor. iPhone kullanıyorsan önce paneli "Ana Ekrana Ekle" ile kur.',
            'failed' => 'Bildirimler açılamadı. Biraz sonra tekrar dene.',
            'unknown_service' => 'Bu tarayıcının bildirim servisi tanınmadı.',
        ],
    ],
];
