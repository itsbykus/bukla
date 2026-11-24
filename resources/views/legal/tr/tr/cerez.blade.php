{{-- TASLAK — avukat kontrolü. Plain text, unescaped here on purpose: always shown escaped ({{ }}). Lists LegalDocuments::cookies() (spec §14). --}}
ÇEREZ POLİTİKASI

{!! $platform !!} ve {!! $platform !!} üzerindeki işletme sayfaları yalnızca hizmetin çalışması için gereken çerezleri kullanır. Reklam, analitik ya da izleme çerezi kullanılmaz; bu yüzden çerez tercihi sorulmaz. İleride böyle bir çerez eklenirse önce izin istenir.

Kullanılan çerezler:
@foreach ($cookies as $name => $cookie)
- {!! $name !!}: {!! $cookie['purpose'] !!} Süre: {!! $cookie['lifetime'] !!}.
@endforeach

Yazı tipleri ve görseller {!! $platform !!}'nın kendi sunucusundan gelir; sayfa açılırken üçüncü taraf bir servise bağlanılmaz. Ödeme adımında iyzico'nun ödeme formu kendi çerezlerini kullanabilir; bunlar iyzico'nun çerez politikasına tabidir.

Çerezleri tarayıcı ayarlarından silebilirsin. Oturum çerezi silinirse yeniden giriş yapman, telefon çerezi silinirse yeniden kod girmen gerekir.
