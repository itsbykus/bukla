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
    'nav' => [
        'payments' => 'Ödemeler',
        'system' => 'Sistem',
    ],
    'orders' => [
        'label' => 'Sipariş',
        'plural_label' => 'Siparişler',
        'tenant' => 'Esnaf',
        'offer' => 'Teklif',
        'amount' => 'Tahsil edilen',
        'commission' => 'Kesinti',
        'to_tenant' => 'Esnafa geçen',
        'status' => 'Durum',
        'payout' => 'Aktarım',
        'account' => 'Hesap',
        'accounts' => [
            'platform' => 'Platform',
            'own' => 'Esnafın kendi hesabı',
        ],
        'paid_at' => 'Ödeme zamanı',
        'month' => 'Ay',
    ],
    'refunds' => [
        'label' => 'İade',
        'plural_label' => 'İadeler',
        'order' => 'Sipariş',
        'amount' => 'İade edilen',
        'commission' => 'Geri verilen kesinti',
        'reason' => 'Kim başlattı',
        'reasons' => [
            'tenant' => 'Esnaf',
            'customer' => 'Müşteri',
            'system' => 'Sistem',
        ],
        'at' => 'Zaman',
    ],
    'subscriptions' => [
        'label' => 'Abonelik',
        'plural_label' => 'Abonelikler',
        'interval' => 'Dönem',
        'intervals' => [
            'monthly' => 'Aylık',
            'yearly' => 'Yıllık',
        ],
        'status' => 'Durum',
        'statuses' => [
            'pending' => 'Başlamadı',
            'active' => 'Aktif',
            'past_due' => 'Ödeme alınamadı',
            'cancelled' => 'İptal edildi',
            'expired' => 'Sona erdi',
        ],
        'period_end' => 'Dönem sonu',
    ],
];
