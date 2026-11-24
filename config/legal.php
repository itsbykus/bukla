<?php

/*
 * Legal texts (spec §3, §14). The text itself lives in resources/views/legal/{country}/{locale}/{key}.blade.php;
 * a lawyer's change goes in through code and bumps the version here (the version is stored next to every consent).
 */
return [
    // Until the lawyer has checked the texts (user's task before Faz 9), every text starts with a visible draft line.
    'draft' => env('LEGAL_DRAFT', true),

    'documents' => [
        // Platform texts, served at /yasal/{key}.
        'kullanim-sartlari' => ['version' => '2026-11-24', 'scope' => 'platform'],
        'aydinlatma' => ['version' => '2026-11-24', 'scope' => 'platform'],
        'veri-isleme' => ['version' => '2026-11-24', 'scope' => 'platform'],
        'cerez' => ['version' => '2026-11-24', 'scope' => 'platform'],
        // Texts made in the tenant's name.
        'musteri-aydinlatma' => ['version' => '2026-11-24', 'scope' => 'tenant'],
        'mesafeli-satis' => ['version' => '2026-11-24', 'scope' => 'tenant'],
        'on-bilgilendirme' => ['version' => '2026-11-24', 'scope' => 'tenant'],
    ],

    // The platform's own identity in its texts. Placeholders until the company exists.
    'company' => [
        'name' => env('LEGAL_COMPANY_NAME', '[Şirket unvanı]'),
        'address' => env('LEGAL_COMPANY_ADDRESS', '[Şirket adresi]'),
        'email' => env('LEGAL_COMPANY_EMAIL', '[KVKK başvuru e-postası]'),
    ],

    // A data subject request is answered within this many days (KVKK m.13).
    'request_days' => 30,

    // How long records are kept (spec §14). Messages and notifications are pruned daily.
    'retention' => [
        'messages_months' => 24,
        'notifications_months' => 12,
        'accounting_years' => 10,
    ],
];
