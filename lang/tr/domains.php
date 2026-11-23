<?php

return [
    'title' => 'Alan adı',
    'fields' => ['domain' => 'Alan adın'],
    'help' => ['domain' => 'Satın aldığın alan adını yaz, örneğin salonum.com ya da randevu.salonum.com.'],
    'save' => 'Kaydet',
    'saved' => 'Alan adın kaydedildi. Şimdi aşağıdaki iki kaydı alan adını aldığın yerde ekle.',
    'verify' => 'Kontrol et',
    'verified' => 'Alan adın doğrulandı. Sayfan birkaç dakika içinde bu adreste açılır.',
    'not_verified' => 'Kayıt henüz görünmüyor. Eklediysen birkaç dakika (bazen birkaç saat) sonra yeniden dene.',
    'remove' => 'Alan adını kaldır',
    'state' => [
        'pending' => 'Doğrulama bekliyor',
        'verified' => ':domain doğrulandı',
    ],
    'steps' => [
        'txt' => '1. TXT kaydı ekle (alan adının senin olduğunu gösterir)',
        'name' => 'Ad',
        'value' => 'Değer',
        'cname' => '2. :domain için CNAME kaydı ekle, hedef:',
        'wait' => 'İki kaydı ekledikten sonra "Kontrol et"e bas.',
    ],
    'errors' => [
        'invalid' => 'Geçerli bir alan adı yaz (örneğin salonum.com). Bukla adresleri burada kullanılamaz.',
        'taken' => 'Bu alan adı başka bir işletmeye bağlı.',
    ],
];
