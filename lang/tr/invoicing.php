<?php

// E-arşiv invoices in the tenant's name (Faz 10). Voice: "sen", short.
return [
    'title' => 'e-Arşiv fatura',
    'connect' => 'Paraşüt hesabını bağla',
    'reconnect' => 'Yeniden bağla',
    'disconnect' => 'Bağlantıyı kaldır',
    'disconnect_help' => 'Yeni siparişlere fatura kesilmez. Kesilmiş faturaların Paraşüt\'te kalır.',
    'connected' => 'Paraşüt hesabın bağlandı.',
    'saved' => 'Fatura ayarların kaydedildi.',
    'status' => [
        'none' => 'Paraşüt hesabını bağlarsan Bukla\'dan ödenen her siparişe senin adına e-arşiv fatura kesilir. Paraşüt aboneliğin ve e-arşiv başvurun açık olmalı.',
        'connected' => 'Paraşüt bağlı: :company. Ödenen siparişlere e-arşiv fatura kesiliyor.',
        'disconnected' => 'Paraşüt bağlantın koptu. Fatura kesilmiyor; yeniden bağla.',
    ],
    'fields' => [
        'vat_rate' => 'KDV oranı',
        'auto_issue' => 'Ödenen siparişe faturayı kendiliğinden kes',
    ],
    'help' => [
        'vat_rate' => 'Fiyatların KDV dahil kabul edilir. Fatura bu orana göre KDV hariç tutar ve KDV olarak bölünür.',
        'auto_issue' => 'Kapatırsan faturaları Kazançlar\'dan tek tek kesebilirsin.',
    ],
    'errors' => [
        'connect' => 'Paraşüt bağlanamadı. Hesabında aktif bir şirket olduğundan emin ol, sonra tekrar dene.',
    ],
];
