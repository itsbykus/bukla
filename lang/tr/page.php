<?php

return [
    'title' => 'Sayfam',
    'saved' => 'Sayfan güncellendi.',
    'days' => 'gün',
    'hours' => 'saat',
    'sections' => [
        'profile' => 'Tanıtım',
        'socials' => 'Sosyal hesaplar',
        'links' => 'Linkler',
        'testimonials' => 'Yorumlar',
        'booking' => 'Randevu ayarları',
    ],
    'fields' => [
        'headline' => 'Kısa tanıtım (adının altında görünür)',
        'bio' => 'Hakkında',
        'address' => 'Adres',
        'map_url' => 'Harita linki',
        'whatsapp' => 'WhatsApp numaran',
        'theme_color' => 'Sayfa rengi',
        'link_label' => 'Başlık',
        'link_url' => 'Link',
        'author' => 'Kim yazdı',
        'text' => 'Yorum',
        'rating' => 'Puan',
        'min_notice' => 'En az ne kadar önceden',
        'max_advance' => 'En fazla kaç gün sonrası',
        'slot_step' => 'Saat aralığı',
        'max_open_per_phone' => 'Bir numaraya en fazla bekleyen randevu',
        'attempts_per_hour' => 'Bir kişiden saatte en fazla deneme',
        'cancel_notice_hours' => 'Ücretsiz iptal süresi',
        'reschedule_max' => 'En fazla erteleme',
    ],
    'help' => [
        'max_open_per_phone' => 'Aynı telefonla tutulabilecek ileri tarihli randevu sayısı.',
        'attempts_per_hour' => 'Sahte randevu yağmuruna karşı. Aynı internet bağlantısından gelen denemeler sayılır.',
        'cancel_notice_hours' => 'Randevudan bu kadar saat öncesine kadar iptal ücretsiz. Sonra iptal eden müşteriye ödemesi iade edilmez, paket seansı geri yüklenmez.',
        'reschedule_max' => 'Müşteri bir randevuyu en fazla kaç kez erteleyebilir. 0 yazarsan müşteri erteleyemez.',
    ],
    'actions' => [
        'add_link' => 'Link ekle',
        'add_testimonial' => 'Yorum ekle',
        'view' => 'Sayfamı görüntüle',
    ],
    'validation' => [
        'url' => 'Link https:// ile başlamalı.',
    ],
];
