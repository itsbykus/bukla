<?php

return [
    'limit_reached' => 'Paketinizde en fazla :limit aktif personel olabilir. Daha fazlası için paketinizi yükseltin.',
    'staff' => 'Personel',
    'staff_plural' => 'Personel',
    'sections' => [
        'working_hours' => 'Çalışma saatleri',
        'time_offs' => 'İzinler',
    ],
    'fields' => [
        'name' => 'Ad',
        'is_active' => 'Aktif',
        'sort' => 'Sıra',
        'weekday' => 'Gün',
        'starts_at' => 'Başlangıç',
        'ends_at' => 'Bitiş',
        'ranges' => 'Çalışma aralığı',
        'off_from' => 'Başlangıç',
        'off_until' => 'Bitiş',
        'reason' => 'Açıklama',
    ],
    'actions' => [
        'add_range' => 'Aralık ekle',
    ],
    'validation' => [
        'end_after_start' => 'Bitiş saati başlangıçtan sonra olmalı.',
    ],
    'weekdays' => [
        1 => 'Pazartesi', 2 => 'Salı', 3 => 'Çarşamba', 4 => 'Perşembe', 5 => 'Cuma', 6 => 'Cumartesi', 7 => 'Pazar',
    ],
];
