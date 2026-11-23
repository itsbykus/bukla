<?php

// Ön muhasebe (Faz 6). Voice: "sen", short.
return [
    'entry' => 'Gelir/gider kaydı',
    'entries' => 'Gelir ve gider',
    'types' => [
        'income' => 'Gelir',
        'expense' => 'Gider',
    ],
    'categories' => [
        'sales' => 'Online satış',
        'service' => 'Hizmet (salonda)',
        'product' => 'Ürün satışı',
        'other_income' => 'Diğer gelir',
        'platform_fee' => 'Bukla kesintisi',
        'rent' => 'Kira',
        'supplies' => 'Malzeme',
        'salary' => 'Maaş',
        'tax' => 'Vergi',
        'marketing' => 'Reklam',
        'other_expense' => 'Diğer gider',
    ],
    'sources' => [
        'auto' => 'Otomatik',
        'manual' => 'Sen girdin',
    ],
    'fields' => [
        'date' => 'Tarih',
        'type' => 'Tür',
        'category' => 'Kategori',
        'amount' => 'Tutar',
        'description' => 'Açıklama',
        'source' => 'Kaynak',
    ],
    'report' => [
        'title' => 'Aylık rapor',
        'pick_month' => 'Ay seç',
        'excel' => 'Excel indir',
        'print' => 'Yazdır / PDF',
        'period' => 'Dönem: :month',
        'income' => 'Gelir',
        'expense' => 'Gider',
        'net' => 'Net',
        'by_category' => 'Kategorilere göre',
        'empty' => 'Bu ay kayıt yok.',
    ],
    'export' => [
        'date' => 'Tarih',
        'type' => 'Tür',
        'category' => 'Kategori',
        'description' => 'Açıklama',
        'amount' => 'Tutar (TL)',
        'net' => 'Net',
    ],
];
