{{-- TASLAK — avukat kontrolü. Plain text, unescaped here on purpose: always shown escaped ({{ }}). Made in the tenant's name (spec §14). --}}
KİŞİSEL VERİLERİN İŞLENMESİ HAKKINDA AYDINLATMA METNİ

Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) m.10 uyarınca, {!! $seller['name'] !!} ("hizmet veren") tarafından hazırlanmıştır.

1. Veri sorumlusu
Kişisel verilerinin veri sorumlusu hizmet verendir: {!! $seller['name'] !!}, {!! $seller['address'] !!}, {!! $seller['phone'] !!}, {!! $seller['email'] !!}.
Randevu ve ödeme altyapısını sağlayan {!! $platform !!} ({!! $company['name'] !!}), hizmet veren adına veri işleyendir.

2. İşlenen veriler
- Kimlik ve iletişim: adın, telefon numaran, e-posta adresin (verdiysen).
- İşlem: randevuların, satın aldığın paket, üyelik ve dosyalar, ödeme tutarları ve durumları, iptal ve iadeler.
- Gönderilen mesajlar: sana giden onay, hatırlatma ve ödeme mesajlarının türü ve zamanı.
- Hizmet veren tarafından tutulan notlar. Hizmetin niteliğine göre (ör. diyetisyen, psikolog) sağlık verisi gibi özel nitelikli veri içerebilir; bu notlar şifreli saklanır.
- Güvenlik: telefon doğrulama kayıtları, onay verdiğin andaki IP adresi.
Kart bilgilerin hizmet veren ya da {!! $platform !!} tarafından saklanmaz; ödeme kuruluşu iyzico tarafından işlenir.

3. Amaçlar ve hukuki sebepler
- Randevunun ve satın alımın yapılması, hatırlatma ve bilgilendirme mesajlarının gönderilmesi: sözleşmenin kurulması ve ifası (KVKK m.5/2-c).
- Ödeme, iade ve muhasebe kayıtlarının tutulması: hukuki yükümlülük (m.5/2-ç).
- Telefon numarasının doğrulanması ve kötüye kullanımın önlenmesi: meşru menfaat (m.5/2-f).
- Hizmetle ilgili notlar: hizmetin ifası; özel nitelikli veriler için KVKK m.6'daki şartlar.

4. Aktarım
Verilerin yalnızca bu amaçlar için ve gerektiği kadar şunlara aktarılır:
- {!! $platform !!} (veri işleyen): altyapı, saklama ve mesaj gönderimi.
- iyzico (ödeme kuruluşu): ödeme ve iade.
- Meta Platforms (WhatsApp): onay, hatırlatma ve doğrulama mesajları.
- Google (hizmet veren takvimini bağladıysa): randevunun takvime yazılması.
- E-posta sağlayıcısı: e-posta adresini verdiysen bilgilendirme ve dosya teslim e-postaları.
- Sunucular Almanya ve Finlandiya'dadır (Hetzner). Yurt dışına aktarım KVKK m.9 uyarınca standart sözleşmeyle yapılır.

5. Saklama süreleri
- Mesaj kayıtları {!! $retention['messages_months'] !!} ay sonra silinir.
- Ödeme ve muhasebe kayıtları yasal süre boyunca ({!! $retention['accounting_years'] !!} yıl) saklanır.
- Diğer veriler, hizmet ilişkisi sürdükçe ya da silinmesini isteyene kadar saklanır.

6. Hakların (KVKK m.11)
Verilerinin işlenip işlenmediğini öğrenme, bilgi isteme, düzeltilmesini ya da silinmesini isteme, aktarıldığı kişileri öğrenme ve itiraz etme hakkın vardır.
- "Randevularım" sayfasından verilerini indirebilir ve silinmesini isteyebilirsin.
- Hizmet verene yukarıdaki iletişim bilgilerinden de başvurabilirsin.
Başvurun en geç {!! $requestDays !!} gün içinde yanıtlanır. Silme talebinde adın, telefonun, e-postan, notlar ve mesaj kayıtları silinir. Ödeme ve muhasebe kayıtların (tutarlar ve sözleşme onayın: metnin kopyası, onay zamanı ve onay verdiğin andaki IP adresi) yasal süre boyunca saklanır. Hizmet verenin kendi takviminde (ör. Google Takvim) duran eski randevu kayıtlarını hizmet veren ayrıca siler.
