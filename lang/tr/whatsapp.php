<?php

// WhatsApp templates (Meta approves these texts) and the e-mail fallback. Voice: "sen", short.
return [
    'templates' => [
        'confirmation' => "Merhaba {{1}}, {{2}} randevun onaylandı.\n{{3}} · {{4}}\nRandevunu buradan yönetebilirsin: {{5}}",
        'reminder' => "Merhaba {{1}}, {{2}} randevunu hatırlatırız.\n{{3}} · {{4}}\nGelemeyeceksen buradan iptal et ya da ertele: {{5}}",
        'rescheduled' => "Merhaba {{1}}, {{2}} randevunun saati değişti.\n{{3}} · yeni saat: {{4}}\nRandevun: {{5}}",
        'cancelled' => "Merhaba {{1}}, {{2}} randevun iptal edildi.\n{{3}} · {{4}}",
        'digital' => 'Merhaba {{1}}, {{2}} adlı satıcıdan aldığın {{3}} hazır. İndirme linkin: {{4}}',
        'otp' => '{{1}} doğrulama kodun.',
    ],
    'subjects' => [
        'confirmation' => 'Randevun onaylandı',
        'reminder' => 'Randevu hatırlatması',
        'rescheduled' => 'Randevunun saati değişti',
        'cancelled' => 'Randevun iptal edildi',
        'digital' => 'Dosyan hazır',
    ],
];
