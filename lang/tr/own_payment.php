<?php

return [
    'title' => 'Kendi iyzico hesabım',
    'fields' => [
        'api_key' => 'API anahtarı',
        'secret_key' => 'Gizli anahtar',
    ],
    'status' => [
        'none' => 'Ödemeler Bukla üzerinden alınıyor. Kendi iyzico üye işyeri hesabını bağlarsan para doğrudan hesabına geçer ve kesinti alınmaz. Anahtarları iyzico panelinde Ayarlar → Firma Ayarları\'nda bulursun.',
        'connected' => 'Kendi iyzico hesabın bağlı (API anahtarı sonu :last4). Yeni ödemeler doğrudan hesabına geçer, kesinti alınmaz.',
    ],
    'save' => 'Kaydet ve doğrula',
    'saved' => 'Anahtarların doğrulandı. Yeni ödemeler kendi hesabına geçecek.',
    'remove' => 'Bağlantıyı kaldır',
    'remove_help' => 'Yeni ödemeler yeniden Bukla üzerinden alınır. Bu hesapla alınmış ödemelerin iadesi yine bu hesaptan yapılır.',
    'errors' => [
        'invalid' => 'Anahtarlar doğrulanamadı. iyzico panelindeki canlı anahtarları kopyaladığından emin ol.',
        'seller' => 'Önce Sayfam\'da adresini ve telefonunu gir. Müşterinin onayladığı sözleşmede satıcı bilgisi olarak görünür.',
    ],
];
