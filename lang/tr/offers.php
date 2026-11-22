<?php

return [
    'label' => 'Hizmet',
    'plural_label' => 'Hizmetler',
    'minutes' => 'dk',
    'sections' => [
        'price_time' => 'Fiyat ve süre',
    ],
    'fields' => [
        'name' => 'Hizmet adı',
        'category' => 'Kategori',
        'description' => 'Açıklama',
        'image' => 'Görsel',
        'price' => 'Fiyat',
        'compare_at_price' => 'İndirimsiz fiyat',
        'duration' => 'Süre',
        'buffer' => 'Sonrasında ara',
        'location' => 'Yer',
        'staff' => 'Hizmeti verenler',
        'is_active' => 'Satışta',
        'sort' => 'Sıra',
    ],
    'locations' => [
        'in_person' => 'Yüz yüze',
        'online' => 'Online',
        'both' => 'Yüz yüze veya online',
    ],
    'validation' => [
        'price' => 'Örnek: 350 veya 350,50',
    ],
];
