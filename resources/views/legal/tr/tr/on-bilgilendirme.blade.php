{{-- TASLAK — avukat kontrolü (Faz 8). Plain text, unescaped here on purpose: the exact text is copied onto the order and must always be shown escaped. --}}
ÖN BİLGİLENDİRME FORMU

Hizmet veren: {!! $seller['name'] !!}, {!! $seller['address'] !!}, {!! $seller['phone'] !!}, {!! $seller['email'] !!}
Hizmet: {!! $service !!}@if ($when), {!! $when !!}@endif @if ($kind === 'package')({!! $sessions !!} seans, {!! $validityDays !!} gün geçerli)@endif

Toplam bedel (KDV dahil): {!! $total !!}. Şimdi ödenen: {!! $amountNow !!}.@if ($remainder) Kalan {!! $remainder !!} hizmet sırasında ödenir.@endif

Ödeme iyzico güvenli ödeme sayfasında kartla yapılır. @if ($kind === 'package')Paket, ödeme onaylanınca telefon numarana tanımlanır.@elseif ($kind === 'digital')Dosya, ödeme onaylanınca süreli bir indirme linkiyle hemen teslim edilir.@else Randevu, ödeme onaylanınca kesinleşir.@endif

@if ($kind === 'digital')
Anında teslim edilen dijital içerikte cayma hakkı yoktur (Mesafeli Sözleşmeler Yönetmeliği m.15/ğ).
@else
Belirli bir tarih ve saatte verilen hizmetlerde cayma hakkı kullanılamayabilir; iptal ve iade hizmet verenin kurallarına göre yapılır.
@endif
Şikâyet ve başvurular için hizmet verenle ya da {!! $platform !!} ile iletişime geçebilirsin.
