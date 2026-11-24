{{-- TASLAK — avukat kontrolü. Plain text, unescaped here on purpose: always shown escaped ({{ }}). The platform's own notice (spec §14). --}}
{!! mb_strtoupper($platform) !!} AYDINLATMA METNİ

Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) m.10 uyarınca, {!! $platform !!} hizmetini sunan {!! $company['name'] !!} ("{!! $platform !!}") tarafından hazırlanmıştır.

1. Kimin verisi, hangi rolle
- {!! $platform !!}'yı kullanan işletmelerin (esnaf) ve çalışanlarının verileri: {!! $platform !!} veri sorumlusudur.
- İşletmelerin müşterilerinin verileri: veri sorumlusu ilgili işletmedir, {!! $platform !!} onun adına veri işleyendir. Müşteriler için her işletmenin sayfasında ayrı bir aydınlatma metni bulunur.

2. İşlenen veriler (işletmeler ve çalışanlar)
- Kimlik ve iletişim: ad, e-posta, telefon.
- Hesap ve güvenlik: parola (geri döndürülemez biçimde), iki aşamalı doğrulama bilgileri, giriş ve işlem kayıtları, IP adresi.
- Ödeme alma bilgileri: T.C. kimlik ya da vergi numarası, IBAN, adres (iyzico alt üye kaydı için).
- Abonelik ve faturalama: paket, ödeme ve fatura bilgileri. Kart bilgileri {!! $platform !!} tarafından saklanmaz.
- Destek talepleri ve yazışmalar.

3. Amaçlar ve hukuki sebepler
- Hesabın açılması ve hizmetin sunulması: sözleşmenin kurulması ve ifası (KVKK m.5/2-c).
- Ödemelerin alınması, aktarılması, fatura ve muhasebe: hukuki yükümlülük (m.5/2-ç).
- Hesap güvenliği, kötüye kullanımın önlenmesi, işlem kayıtları: meşru menfaat (m.5/2-f).
- Destek taleplerinin yanıtlanması: sözleşmenin ifası.

4. Aktarım
- iyzico (ödeme kuruluşu): alt üye kaydı, tahsilat, aktarım ve abonelik.
- Meta Platforms (WhatsApp): işletmenin bağladığı numaradan ve platform numarasından mesaj gönderimi.
- Google (işletme takvimini bağladıysa): takvim senkronu.
- E-posta sağlayıcısı: bildirim ve doğrulama e-postaları.
- Sunucular Almanya ve Finlandiya'dadır (Hetzner). Yurt dışına aktarım KVKK m.9 uyarınca standart sözleşmeyle yapılır ve Kurul'a bildirilir.
- Yetkili kamu kurumları: yasal zorunluluk hâlinde.

5. Saklama süreleri
- Hesap verileri hesap açık kaldıkça saklanır.
- Ödeme, fatura ve muhasebe kayıtları yasal süre boyunca ({!! $retention['accounting_years'] !!} yıl) saklanır.
- Bildirimler {!! $retention['notifications_months'] !!} ay sonra silinir. İşlem kayıtları güvenlik için silinmez.

6. Hakların (KVKK m.11)
Verilerinin işlenip işlenmediğini öğrenme, bilgi isteme, düzeltilmesini ya da silinmesini isteme, aktarıldığı kişileri öğrenme ve itiraz etme hakkın vardır. Başvurunu {!! $company['email'] !!} adresine ya da {!! $company['address'] !!} adresine yazılı olarak iletebilirsin. Başvurun en geç {!! $requestDays !!} gün içinde yanıtlanır.
