<?php

// WhatsApp booking assistant (Faz 10). Voice: "sen", short.
return [
    'title' => 'Yapay zekâ ile randevu',
    'fields' => [
        'enabled' => 'WhatsApp numarama yazan müşterilere yapay zekâ yanıt versin',
    ],
    'help' => [
        'toggle' => 'Müşterin numarana "yarın 3\'te boş musun?" diye yazınca yapay zekâ boş saatleri söyler, onay alınca ödemesiz hizmetlerde randevuyu kendisi açar. Ödemeli hizmetlerde sayfanın linkini verir. Yapamadığını sana bırakır ve panelde haber verir.',
    ],
    'fallback' => 'Bunu işletmeye ilettim, en kısa sürede sana dönecekler.',
    'text_only' => 'Şu an yalnızca yazılı mesajları okuyabiliyorum. Ne istediğini yazar mısın?',
    'reasons' => [
        'daily_limit' => 'Bugünkü yapay zekâ yanıt sınırı doldu.',
        'assistant_stopped' => 'Yapay zekâ bu konuda yardımcı olamadı.',
    ],
];
