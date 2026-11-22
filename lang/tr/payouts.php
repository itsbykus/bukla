<?php

// Settings → "Ödeme alma" (iyzico sub-merchant). Voice: docs/brand/MARKA-KITABI.md.
return [
    'group' => 'Ayarlar',
    'title' => 'Ödeme alma',
    'save' => 'Kaydet ve gönder',
    'saved' => 'Bilgilerin kaydedildi. Artık ödeme alabilirsin.',
    'status' => [
        'draft' => 'Kapora ya da tam ödeme almak için bilgilerini gir. Paran randevudan sonra bu IBAN\'a aktarılır.',
        'active' => 'Ödeme almaya hazırsın.',
        'rejected' => 'Bilgilerin reddedildi: :reason',
    ],
    'types' => [
        'personal' => 'Bireysel (şirketim yok)',
        'private_company' => 'Şahıs şirketi',
        'limited_company' => 'Limited ya da anonim şirket',
    ],
    'fields' => [
        'type' => 'Satıcı tipi',
        'contact_name' => 'Adın',
        'contact_surname' => 'Soyadın',
        'email' => 'E-posta',
        'gsm_number' => 'Cep telefonu',
        'address' => 'Adres',
        'identity_number' => 'TC kimlik numarası',
        'iban' => 'IBAN',
        'legal_company_title' => 'Şirket unvanı',
        'tax_office' => 'Vergi dairesi',
        'tax_number' => 'Vergi numarası',
    ],
    'help' => [
        'identity_number' => 'Ödeme kuruluşu iyzico kimliğini doğrulamak için ister. Kimseyle paylaşılmaz.',
    ],
    'validation' => [
        'tckn' => 'TC kimlik numarasını kontrol et.',
        'vkn' => 'Vergi numarasını kontrol et. 10 hane olmalı.',
        'iban' => 'IBAN\'ı kontrol et. TR ile başlayan 26 karakter olmalı.',
        'phone' => 'Telefon numaranı kontrol et. Örnek: 0532 123 45 67',
    ],
    'admin' => [
        'label' => 'Satıcı onayı',
        'plural_label' => 'Satıcı onayları',
        'tenant' => 'Esnaf',
        'type' => 'Tip',
        'status' => 'Durum',
        'reason' => 'Sebep',
        'registered_at' => 'Kayıt',
        'statuses' => [
            'draft' => 'Gönderilmedi',
            'active' => 'Aktif',
            'rejected' => 'Reddedildi',
        ],
    ],
];
