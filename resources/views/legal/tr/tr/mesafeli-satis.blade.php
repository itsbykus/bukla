{{-- TASLAK — avukat kontrolü (Faz 8). Plain text, unescaped here on purpose: the exact text is copied onto the order and must always be shown escaped. --}}
MESAFELİ HİZMET SÖZLEŞMESİ

1. Taraflar
Hizmet veren: {!! $seller['name'] !!}
Adres: {!! $seller['address'] !!}
Telefon: {!! $seller['phone'] !!}
E-posta: {!! $seller['email'] !!}

Alıcı: Randevuyu alan ve ödemeyi yapan kişi.

Aracı hizmet sağlayıcı: {!! $platform !!}. {!! $platform !!} hizmetin tarafı değildir; randevu ve ödeme altyapısını sağlar.

2. Hizmet
Hizmet: {!! $service !!}
@if ($when)
Tarih ve saat: {!! $when !!}
@endif
@if ($kind === 'package')
Kapsam: {!! $sessions !!} seans, satın alımdan itibaren {!! $validityDays !!} gün geçerli. Seanslar, hizmet verenin müsait saatlerinden randevu alınarak kullanılır.
@elseif ($kind === 'membership')
Kapsam: @if ($sessions)Her üyelik ayında {!! $sessions !!} seans.@else Kapsadığı hizmetlerden üyelik ayı boyunca sınırsız randevu.@endif Randevular, hizmet verenin müsait saatlerinden alınır.
Üyelik bir takvim ayı geçerlidir ve kendiliğinden yenilenmez. Kartından otomatik çekim yapılmaz. Üyeliğin bitmeden {!! $renewalNoticeDays !!} gün önce sana bir yenileme linki gönderilir; yenilemek isteğe bağlıdır. Yeni ay, önceki ayın bittiği andan başlar.
@endif
Hizmetin toplam bedeli (KDV dahil): {!! $total !!}
Şimdi ödenen tutar: {!! $amountNow !!}
@if ($remainder)
Kalan {!! $remainder !!} hizmet sırasında hizmet verene ödenir.
@endif

3. Ödeme
Ödeme, lisanslı ödeme kuruluşu iyzico üzerinden kartla alınır. Kart bilgileri {!! $platform !!} tarafından saklanmaz.

4. Cayma hakkı
@if ($kind === 'membership')
Henüz başlamamış ve hiç kullanılmamış bir üyelik ayı için hizmet verenden iade isteyebilirsin. Başlamış bir üyelik ayı iade edilmez.
@elseif ($kind === 'digital')
Elektronik ortamda anında ifa edilen ve tüketiciye anında teslim edilen gayrimaddi mallarda, Mesafeli Sözleşmeler Yönetmeliği m.15/ğ uyarınca cayma hakkı yoktur. Alıcı, dosyanın ödeme onaylanınca hemen teslim edilmesini ve bu nedenle cayma hakkının kalkmasını onaylar.
@else
Belirli bir tarih ve saatte verilecek hizmetlerde, 6502 sayılı Kanun ve Mesafeli Sözleşmeler Yönetmeliği uyarınca cayma hakkı kullanılamayabilir. İptal ve iade, hizmet verenin iptal kurallarına göre yapılır.
@endif

5. Uyuşmazlık
Uyuşmazlıklarda Tüketici Hakem Heyetleri ve Tüketici Mahkemeleri yetkilidir.
