<?php

// WhatsApp templates (Meta approves these texts) and the e-mail fallback. Voice: "sen", short.
return [
    'templates' => [
        'confirmation' => "Merhaba {{1}}, {{2}} randevun onaylandı.\n{{3}} · {{4}}\nRandevunu buradan yönetebilirsin: {{5}}",
        'reminder' => "Merhaba {{1}}, {{2}} randevunu hatırlatırız.\n{{3}} · {{4}}\nGelemeyeceksen buradan iptal et ya da ertele: {{5}}",
        'rescheduled' => "Merhaba {{1}}, {{2}} randevunun saati değişti.\n{{3}} · yeni saat: {{4}}\nRandevun: {{5}}",
        'cancelled' => "Merhaba {{1}}, {{2}} randevun iptal edildi.\n{{3}} · {{4}}",
        'digital' => 'Merhaba {{1}}, {{2}} adlı satıcıdan aldığın {{3}} hazır. İndirme linkin: {{4}}',
        'payment_link' => 'Merhaba {{1}}, {{2}} sana {{3}} için ödeme linki gönderdi: {{4}}',
        'membership_renewal' => 'Merhaba {{1}}, {{2}} üyeliğin {{3}} tarihinde bitiyor. Yenilemek için: {{4}}',
        'package_balance' => 'Merhaba {{1}}, {{2}} paketinde {{3}} seans kaldı. Son gün: {{4}}.',
        'otp' => '{{1}} doğrulama kodun.',
    ],
    'subjects' => [
        'confirmation' => 'Randevun onaylandı',
        'reminder' => 'Randevu hatırlatması',
        'rescheduled' => 'Randevunun saati değişti',
        'cancelled' => 'Randevun iptal edildi',
        'digital' => 'Dosyan hazır',
        'payment_link' => 'Ödeme linkin',
        'membership_renewal' => 'Üyeliğini yenile',
        'package_balance' => 'Paket bakiyen',
    ],
    // Example values for the panel preview, in template parameter order.
    'samples' => [
        'confirmation' => ['Zeynep', 'Kadir Berber', 'Saç kesimi', '25 Kasım Çarşamba 14.00', 'bukla.app/…'],
        'reminder' => ['Zeynep', 'Kadir Berber', 'Saç kesimi', '25 Kasım Çarşamba 14.00', 'bukla.app/…'],
        'rescheduled' => ['Zeynep', 'Kadir Berber', 'Saç kesimi', '26 Kasım Perşembe 15.00', 'bukla.app/…'],
        'cancelled' => ['Zeynep', 'Kadir Berber', 'Saç kesimi', '25 Kasım Çarşamba 14.00'],
        'digital' => ['Zeynep', 'Kadir Berber', 'Beslenme Rehberi', 'bukla.app/indir/…'],
        'payment_link' => ['Zeynep', 'Kadir Berber', '4 Seans Paketi', 'bukla.app/kadirberber/ode/…'],
        'membership_renewal' => ['Zeynep', 'Aylık sınırsız kesim', '10 Şubat', 'bukla.app/kadirberber/ode/…'],
        'package_balance' => ['Zeynep', '4 Seans Paketi', '3', '4 Nisan 2027'],
    ],
    'title' => 'WhatsApp',
    'connected' => 'WhatsApp numaran bağlandı. Mesaj şablonların Meta onayına gönderildi.',
    'saved' => 'Hatırlatma saatlerin kaydedildi.',
    'disconnect_confirm' => 'Bildirimler numarandan gitmeyi bırakır. Numaranı istediğin zaman yeniden bağlayabilirsin.',
    'status' => [
        'connected' => 'Bağlı: :phone. Bildirimler senin numarandan gidiyor.',
        'not_connected' => 'WhatsApp numaran bağlı değil.',
        'broken' => 'WhatsApp bağlantın koptu (:reason).',
    ],
    'rule' => [
        'platform' => "Bağlayana kadar bildirimler Bukla'nın numarasından gider (bu ay :count/:limit).",
        'email' => 'Bağlayana kadar bildirimler müşteriye e-postayla gider.',
    ],
    'sections' => [
        'templates' => 'Mesajlar',
        'reminders' => 'Hatırlatmalar',
    ],
    'fields' => [
        'reminder_first' => 'İlk hatırlatma',
        'reminder_second' => 'İkinci hatırlatma',
    ],
    'help' => [
        'reminders' => 'Randevudan kaç saat önce hatırlatılsın? Boş bırakırsan o hatırlatma gitmez.',
        'connect' => 'Facebook penceresinde işletme numaranı seç. WhatsApp Business uygulamasını kullanıyorsan uygulaman çalışmaya devam eder.',
    ],
    'actions' => [
        'connect' => "WhatsApp'ı bağla",
        'connect_fake' => 'Deneme bağlantısı kur',
        'disconnect' => 'Bağlantıyı kaldır',
    ],
    'template_status' => [
        'APPROVED' => 'Onaylandı',
        'PENDING' => 'Meta inceliyor',
        'REJECTED' => 'Reddedildi',
        'PAUSED' => 'Durduruldu',
        'DISABLED' => 'Kapatıldı',
        'none' => 'Bağlanınca oluşturulur',
    ],
    'banner' => 'WhatsApp bağlantın koptu.',
    'banner_link' => 'Yeniden bağla →',
    'admin' => [
        'column' => 'WhatsApp',
        'connected' => 'Bağlı',
        'disconnected' => 'Koptu',
        'none' => 'Yok',
        'broken_filter' => 'Bağlantısı kopanlar',
    ],
    'errors' => [
        'connect' => 'WhatsApp bağlanamadı. Facebook penceresinde doğru işletme hesabını ve numarayı seçtiğinden emin ol, sonra tekrar dene.',
    ],
];
