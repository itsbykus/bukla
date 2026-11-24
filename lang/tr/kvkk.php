<?php

// KVKK data subject requests (spec §14). Voice: docs/brand/MARKA-KITABI.md.
return [
    'erased_name' => 'Silinmiş müşteri',
    'section' => 'Verilerin',
    'download' => 'Verilerimi indir',
    'erase' => 'Verilerimin silinmesini iste',
    'erase_confirm' => 'Talebin :name işletmesine iletilir ve en geç :days gün içinde yanıtlanır. Silinince randevu geçmişin ve bu sayfadaki kayıtların görünmez. Ödeme kayıtların ve sözleşme onayın (onay zamanı ve IP adresi) yasal süre boyunca saklanır.',
    'erase_requested' => 'Silme talebin alındı. İşletme en geç :days gün içinde yanıtlayacak.',
    'throttled' => 'Çok fazla deneme yaptın. Bir saat sonra tekrar dene.',
    'statuses' => [
        'open' => 'Bekliyor',
        'done' => 'Silindi',
        'rejected' => 'Reddedildi',
    ],
    'panel' => [
        'label' => 'KVKK talebi',
        'plural_label' => 'KVKK talepleri',
        'tenant' => 'Esnaf',
        'customer' => 'Müşteri',
        'customer_id' => 'Müşteri no',
        'requested_at' => 'Talep tarihi',
        'due' => 'Son gün',
        'status' => 'Durum',
        'reason' => 'Ret sebebi',
        'overdue' => 'Süresi geçti',
        'erase' => 'Verileri sil',
        'erase_customer' => 'Müşteriyi sil (KVKK)',
        'erase_confirm' => 'Müşterinin adı, telefonu, e-postası, notları ve mesajları silinir. Ödeme ve muhasebe kayıtları tutarlarıyla kalır. Bu işlem geri alınamaz.',
        'erased' => 'Müşterinin kişisel bilgileri silindi.',
        'reject' => 'Reddet',
        'notification_title' => 'Yeni KVKK talebi',
        'notification_body' => ':name verilerinin silinmesini istedi. En geç :days gün içinde yanıtla.',
    ],
    'export' => [
        'notes_hint' => 'İşletmenin senin hakkında tuttuğu notların içeriği için işletmeye başvurabilirsin.',
    ],
    'open_items' => [
        'future_appointments' => 'Müşterinin gelecekte randevusu var. Önce randevuyu iptal et.',
        'active_package' => 'Müşterinin kullanılmamış seansı ya da süren üyeliği var. Önce paketi kapat ya da iade et.',
    ],
];
