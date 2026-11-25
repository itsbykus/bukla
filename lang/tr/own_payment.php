<?php

return [
    'title' => 'Kendi ödeme hesabım',
    'fields' => [
        'provider' => 'Ödeme kuruluşu',
        'api_key' => 'API anahtarı',
        'secret_key' => 'Gizli anahtar',
        'merchant_id' => 'Mağaza no',
        'merchant_key' => 'Mağaza parolası (merchant_key)',
        'merchant_salt' => 'Mağaza gizli anahtarı (merchant_salt)',
    ],
    'providers' => [
        'iyzico' => 'iyzico',
        'paytr' => 'PayTR',
    ],
    'help' => [
        'paytr_keys' => 'PayTR mağaza panelinde Destek & Kurulum → Entegrasyon Bilgileri\'nde bulursun.',
        'paytr_notification' => 'PayTR mağaza panelinde Destek & Kurulum → Ayarlar → Bildirim URL\'ini şu adres yap: :url',
    ],
    'status' => [
        'none' => 'Ödemeler Bukla üzerinden alınıyor. Kendi iyzico ya da PayTR hesabını bağlarsan para doğrudan hesabına geçer ve kesinti alınmaz. Anahtarları iyzico panelinde Ayarlar → Firma Ayarları\'nda, PayTR panelinde Destek & Kurulum → Entegrasyon Bilgileri\'nde bulursun.',
        'connected' => 'Kendi :provider hesabın bağlı (anahtar sonu :last4). Yeni ödemeler doğrudan hesabına geçer, kesinti alınmaz.',
    ],
    'save' => 'Kaydet ve doğrula',
    'saved' => 'Anahtarların doğrulandı. Yeni ödemeler kendi hesabına geçecek.',
    'remove' => 'Bağlantıyı kaldır',
    'remove_help' => 'Yeni ödemeler yeniden Bukla üzerinden alınır. Bu hesapla alınmış ödemelerin iadesi yine bu hesaptan yapılır.',
    'errors' => [
        'invalid' => 'Anahtarlar doğrulanamadı. Ödeme kuruluşunun panelindeki canlı anahtarları kopyaladığından emin ol.',
        'seller' => 'Önce Sayfam\'da adresini ve telefonunu gir. Müşterinin onayladığı sözleşmede satıcı bilgisi olarak görünür.',
    ],
];
