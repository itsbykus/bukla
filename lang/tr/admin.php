<?php

return [
    'tenants' => [
        'label' => 'Esnaf',
        'plural_label' => 'Esnaflar',
        'plan' => 'Paket',
        'status' => 'Durum',
        'registered_at' => 'Kayıt tarihi',
        'statuses' => [
            'active' => 'Aktif',
            'suspended' => 'Askıda',
        ],
        'actions' => [
            'suspend' => 'Askıya al',
            'activate' => 'Etkinleştir',
            'impersonate' => 'Gözünden bak',
        ],
        'impersonate_confirm' => 'Esnafın panelini sahibi olarak açarsın. Başlangıç, bitiş ve bu sırada yaptığın her değişiklik işlem geçmişine yazılır.',
    ],
    'impersonation' => [
        'banner' => ':name olarak görüntülüyorsun. Yaptığın değişiklikler kayda geçer.',
        'stop' => 'Çık',
    ],
    'stats' => [
        'active_tenants' => 'Aktif esnaf',
        'new_this_month' => 'Bu ay kaydolan',
    ],
];
