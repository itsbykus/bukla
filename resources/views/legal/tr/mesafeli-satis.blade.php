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
@endif
Hizmetin toplam bedeli (KDV dahil): {!! $total !!}
Şimdi ödenen tutar: {!! $amountNow !!}
@if ($remainder)
Kalan {!! $remainder !!} hizmet sırasında hizmet verene ödenir.
@endif

3. Ödeme
Ödeme, lisanslı ödeme kuruluşu iyzico üzerinden kartla alınır. Kart bilgileri {!! $platform !!} tarafından saklanmaz.

4. Cayma hakkı
Belirli bir tarih ve saatte verilecek hizmetlerde, 6502 sayılı Kanun ve Mesafeli Sözleşmeler Yönetmeliği uyarınca cayma hakkı kullanılamayabilir. İptal ve iade, hizmet verenin iptal kurallarına göre yapılır.

5. Uyuşmazlık
Uyuşmazlıklarda Tüketici Hakem Heyetleri ve Tüketici Mahkemeleri yetkilidir.
