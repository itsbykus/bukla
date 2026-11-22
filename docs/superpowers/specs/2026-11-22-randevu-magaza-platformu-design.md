# Bukla (Randevu + Mağaza Platformu): Tasarım Dokümanı

- **Tarih:** 2026-11-22
- **Durum:** Taslak, onay bekliyor
- **Ürün adı:** **Bukla**. Uygulama alanı `bukla.app`, tanıtım sitesi `getbukla.com`. Ad ve alan adları kodda sabit yazılmaz, yapılandırmadan okunur. Marka kimliği §19 ve `docs/brand/`.

> İşaretler: **[Karar]** kullanıcının verdiği karar. **[Öneri/Claude]** kullanıcının itiraz etmediği ya da onayladığı, Claude'un önerdiği karar. **[Builder]** uygulayıcıya bırakılan konu.

---

## 1. Amaç ve neden

Türkiye'de kuaför, berber, diyetisyen, psikolog, koç, danışman ve freelancer gibi hizmet satan küçük işletmeler randevularını büyük ölçüde telefon ve WhatsApp mesajlarıyla yönetiyor. Ödemeyi IBAN'la ya da elden alıyorlar. Mevcut araçlar ya sadece salon randevusuna odaklanıyor (Kolay Randevu, Salonora) ya da sadece ürün satışına (Shopier). Stan Store tarzı "tek link" ürünler ise yabancı ve dolar fiyatlı.

Bu ürün, **hizmet satan herkesin tek bir linkle tanıtım, randevu ve satış yapabildiği** bir SaaS. Sabit menüsü olmayan esnaf ve freelancer'a şunları birlikte veriyor:

- Kişisel bio sayfası ve mağaza
- Ödeme alma (kapora, tam ödeme, paket, üyelik, dijital ürün)
- Kendi WhatsApp numarasından otomatik onay ve hatırlatma
- Basit bir yönetim paneli ve ön muhasebe

**Gelir modeli [Karar]:** Ücretsiz paket ve işlem başına kesinti (Shopier modeli), üstüne aylık abonelikli paketler.

**Büyüme modeli [Karar]:** Baştan geniş kitle hedefleniyor. Tek reklam hesabında meslek grubu başına ayrı reklam kurguları kurulacak. Esnafın kendi müşterisiyle paylaştığı link doğal büyüme kanalı olacak. İlk 10–20 ödeme yapan müşteri reklam ve ücretsiz beta ile bulunacak.

## 2. Hedefler, hedef dışı olanlar, anti-hedefler

### Hedefler

- Esnaf kayıttan yayına **5 dakikada** geçebilmeli. Ödeme bilgileri (TCKN/IBAN) sonradan istenir **[Öneri/Claude]**.
- Müşteri hesap açmadan, sayfadan çıkmadan randevu alıp ödeyebilmeli.
- Fiziksel ürün dışında her şey satılabilmeli: randevu (ödemesiz, kapora ya da tam ödeme), seans paketi, aylık üyelik, indirilebilir dijital dosya **[Karar]**.
- Altyapı baştan **global ve çok dilli** kurulmalı. Pazar şimdilik TR, dil önce TR, sonra EN **[Karar]**.
- Canlıya çıkışın gecikmesi sorun değil. Kapsamdaki her şey hazırlanıp sonra açılacak **[Karar]**.

### Hedef dışı (bu üründe yok)

- Fiziksel ürün satışı, stok, kargo **[Karar]**
- Video eğitim / online kurs (Udemy tarzı) **[Karar]**
- Sepet. Her ürün tek tıkla doğrudan ödenir **[Karar]**
- Native mobil uygulama (ilk sürümde PWA yeterli) **[Öneri/Claude]**

### Anti-hedefler (teknik olarak çalışsa bile başarısızlık sayılacak durumlar) **[Karar]**

- **Kurulumun 5 dakikayı aşması.** Esnaf kayıt olup sayfasını yayına alamadan vazgeçiyorsa ürün başarısızdır. Ödeme bilgisinin ilk adımda istenmesi de bu sayılır.
- **Müşterinin hesap açmaya zorlanması** ya da randevu/ödeme adımında sayfadan atılması.
- **Veri sızıntısı:** Bir esnafın başka bir esnafın verisini görebilmesi.

## 3. Kısıtlar

- **Yasal (TR):**
  - Ödeme ekranında mesafeli satış sözleşmesi ve ön bilgilendirme formu, esnafın bilgileriyle otomatik oluşturulur **[Öneri/Claude]**.
  - Satıcının vergi sorumluluğu kendisindedir, kullanım şartlarında belirtilir.
  - Platform aldığı kesinti ve abonelik ücretleri için kendi e-arşiv/e-faturasını keser.
- **KVKK:**
  - Sunucular yurt dışında (Hetzner, Almanya/Finlandiya). Yurt dışına aktarım için standart sözleşme yapılacak ve 5 iş günü içinde KVKK'ya bildirilecek.
  - Danışan notları (psikolog, diyetisyen) özel nitelikli kişisel veri sayılır. Uygulama seviyesinde ayrıca şifrelenir.
  - Aydınlatma metni ve açık rıza metinleri ayrı tutulur. Çerez tercih yönetimi olur. İlgili kişi başvurusu (silme, erişim) desteklenir.
  - Yasal metin şablonları canlıya çıkmadan avukata kontrol ettirilecek.
- **Bağımlılık:** Kullanıcı az dış bağımlılık istiyor. Supabase ve Cloudflare **kullanılmayacak** **[Karar]**. Kaçınılmaz dış servisler: iyzico (ödeme), Meta WhatsApp Cloud API, bir SMTP e-posta sağlayıcısı, sunucu sağlayıcı (Hetzner) ve alan adı/DNS.
- **Para:** TL enflasyonu nedeniyle tüm fiyatlar ve oranlar superadmin panelinden kod değişikliği olmadan değiştirilebilir olmalı. Gösterilen fiyatlar KDV dahildir.

## 4. Yaklaşımlar

| | Yaklaşım | Artısı | Eksisi |
|---|---|---|---|
| A | Next.js + Supabase Cloud + Cloudflare (Coolify/Hetzner'de) | En hızlı başlangıç | Çok sayıda dış bağımlılık. Kullanıcı reddetti |
| B | Ayrı ön yüz (Next.js) ve ayrı API servisi, kendi PostgreSQL'i | En fazla kontrol | İki uygulama, çift bakım, en uzun süre. Kullanıcı "çok zahmetli" dedi |
| **C1** | **Laravel tek parça uygulama + PostgreSQL, kendi sunucunda (Coolify/Hetzner)** | Giriş, kuyruk, zamanlayıcı, e-posta, çoklu dil ve dosya depolama framework'ün içinde. Az dış bağımlılık. TR'de geliştirici bulmak kolay | Esnaf sayfasının uygulama hissi vermesi için ayrıca ön yüz emeği gerekir |
| C2 | Aynı mimari, Next.js + PostgreSQL + ayrı kütüphaneler | Modern ön yüz | Parça bağımlılığı bu kez kodun içine taşınır |

**Seçilen: C1 (Laravel) [Karar].**

**n8n hiç kullanılmayacak [Karar].** İç operasyon otomasyonları (yeni esnaf bildirimi, haftalık rapor vb.) de Laravel kuyruğu ve zamanlayıcısıyla uygulamanın içinde yapılır.

## 5. Temel kavramlar (veri modeli taslağı)

- **Esnaf (tenant):** Sayfanın ve hesabın sahibi.
  - Bilgileri: meslek, slug (adres adı), dil, para birimi, saat dilimi, ülke, abonelik paketi.
  - Ödeme alma durumu: alt üye onay bekliyor / aktif / reddedildi.
- **Kullanıcı:** Panele giriş yapan kişi.
  - Roller: esnaf sahibi, personel, superadmin.
  - Personel kendi takvimini görür ve yönetir **[Öneri/Claude]**.
- **Personel:** Randevu verilebilen kişi (usta, uzman). Kendi çalışma saatleri ve izinleri vardır. Paket limitine tabidir (1 / 5 / sınırsız).
- **Teklif (satılabilen şey):** Dört tür var.
  1. **Randevu hizmeti:** Süre, fiyat ve hangi personelin verdiği tanımlanır. Ödeme modu üç seçenekten biridir: tam ödeme, kapora (tutar ya da yüzde), ödemesiz ("salonda öde"). **Ödemesiz seçenek her pakette açıktır [Karar].** Ödemesiz randevudan kesinti alınmaz. Yer seçeneği: yüz yüze, online ya da ikisi.
  2. **Seans paketi:** N seanslık bakiye, geçerlilik süresi, hangi hizmetlerde kullanılabileceği.
  3. **Üyelik:** Aylık otomatik tahsilat. Neleri kapsadığı tanımlanır, örneğin "aylık sınırsız kesim" ya da "haftalık kontrol".
  4. **Dijital dosya:** PDF, e-kitap, şablon, ses dosyası vb. İndirilebilir.
- **Müşteri / Danışan:** Telefon numarasıyla tanımlanır. Ad ve isteğe bağlı e-posta tutulur. Hesap ya da şifre yoktur. Paket bakiyesi ve üyelikler telefon numarasına bağlıdır.
- **Sipariş / Ödeme:** Sipariş tek bir teklife aittir (sepet yok). Ödemede brüt tutar, ödeme sağlayıcı ücreti, platform kesintisi, esnafa geçecek net tutar ve iade durumu tutulur.
- **Randevu:** Personel, hizmet, başlangıç ve bitiş zamanı, durum (onaylandı / iptal / ertelendi / gelmedi / tamamlandı), varsa kullanılan paket seansı, online görüşme linki.
- **Danışan notu:** Şifreli tutulur, sadece esnaf ve yetkili personel görür.
- **Gelir/gider kaydı:** Ön muhasebe için. Platform satışları otomatik oluşur, elle de kayıt girilebilir.

Kullanıcıya gösterilen terimler mesleğe göre değişir ("Müşteri" ya da "Danışan", "Usta" ya da "Uzman"). Bu da çeviri katmanında çözülür.

## 6. Esnaf sayfası (herkese açık yüz)

Görsel referans: `.superpowers/brainstorm/*/content/bio-magaza-v2.html`, **A seçeneği** **[Karar]**.

- **İki görünüm, tek sayfa:** **Bio** ve **Mağaza**.
  - Profil başlığı (avatar, ad, kısa unvan, konum) iki görünümde de görünür.
  - Altında **üstte yapışık duran Bio / Mağaza düğmesi** var. Sayfa kaydırılırken de görünür kalır **[Karar]**.
  - Geçiş anlık olur, sayfa yeniden yüklenmez.
- **Adresler:** Her görünümün kendi adresi vardır: `/{slug}` (Bio) ve `/{slug}/magaza`. İkisi de sunucuda oluşturulur (SEO için) ve paylaşılabilir **[Öneri/Claude]**.
- **Varsayılan görünüm her zaman Bio'dur [Karar].** Ayarlanabilir değildir.
- Mağaza düğmesinde ürün sayısı görünür ("Mağaza · 6"). Mağaza boşsa düğme gizlenir **[Öneri/Claude]**.
- **Bio'nun içeriği:** Tanıtım metni, sosyal medya ikonları, sıralanabilir link listesi, öne çıkan "Randevu al" düğmesi, konum ve çalışma saatleri, esnafın elle girdiği müşteri yorumları, WhatsApp'tan yaz düğmesi.
- **Mağazanın içeriği (Shopier tarzı tek sayfa):**
  - Arama kutusu ve kategori filtreleri (Tümü / Randevu / Paketler / Dijital / Üyelik, ya da esnafın kendi kategorileri).
  - İki sütunlu ürün kartları: görsel, rozet, ad, fiyat ve indirimli fiyat.
  - Kart üzerindeki düğme türe göre değişir: "Randevu al" / "Satın al" / "Abone ol".
- **Sepet yok [Karar]:** Her teklif tek tıkla doğrudan ödenir.
- **Randevu penceresi:** "Randevu al"a basınca alttan bir pencere açılır. Sırasıyla tarih, (varsa) personel, saat ve yer (online / yüz yüze) seçilir, sonra ödemeye geçilir. Sayfadan çıkılmaz.
- **Adres yapısı:**
  - Başlangıç ve Standart paketler: `bukla.app/{slug}` ya da `{slug}.bukla.app`. Hangisinin birincil olacağı **[Builder]**, ikisi de desteklenmeli.
  - Standart ve Profesyonel paketler: esnafın kendi alan adı. SSL sertifikası otomatik alınır (§13).
- **Görünüm ayarları:** Esnaf panelden tema rengi, kapak görseli ve logo seçer. Ücretsiz pakette sayfanın altında "bukla ile oluşturuldu" yazısı görünür.

## 7. Satın alma akışı (müşteri tarafı)

1. Müşteri bir teklif seçer. Randevuysa saatini de seçer.
2. Ad ve telefon girer. E-posta isteğe bağlıdır, ama dijital ürün için önerilir.
3. **Telefon doğrulama:** WhatsApp'tan tek kullanımlık kod gönderilir (Meta "authentication" şablonu, platformun kendi numarasından). Aynı cihazda doğrulanmış numara bir süre hatırlanır. Süre **[Builder]**.
4. Mesafeli satış sözleşmesi ve ön bilgilendirme formu gösterilir ve onaylanır. KVKK aydınlatma metnine link verilir.
5. iyzico ödeme formu açılır ve tam ödeme ya da kapora alınır. Hizmet ödemesizse bu adım atlanır, randevu telefon doğrulamasıyla kesinleşir.
6. Ödeme onaylanınca:
   - Randevu kesinleşir.
   - Esnafın WhatsApp numarasından onay mesajı gider. İçinde "Randevularım" linki vardır.
   - Dijital üründe süreli indirme linki WhatsApp'tan ve e-postayla gönderilir.
7. **"Randevularım" sayfası:** WhatsApp'tan gelen imzalı link ve telefon doğrulamasıyla açılır. Hesap yoktur. Gelecek randevular, kalan paket seansları ve aktif üyelikler görünür. Müşteri buradan iptal ve erteleme yapabilir.

**İptal ve erteleme kuralları [Karar]:** Esnaf belirler. Örneğin "X saat öncesine kadar ücretsiz iptal, sonrasında kapora iade edilmez" ve "en fazla N kez erteleme".

**İade [Öneri/Claude]:** İptal kuralı iade gerektiriyorsa iyzico üzerinden kısmi ya da tam iade yapılır. Platform kesintisi aynı oranda iade edilir. Paket seansı kullanılmışsa seans bakiyeye geri yüklenir.

## 8. Randevu motoru

- **Müsaitlik hesabı:** Esnafın ve personelin haftalık çalışma saatleri, mola ve izin blokları, hizmet süresi ve randevular arası tampon süresi birlikte hesaplanır. Ne kadar önceden randevu alınabileceği (minimum ve maksimum süre) tanımlanır.
- **Personel seçimi:** Müşteri ister belirli bir personeli ister "Farketmez"i seçer. Farketmez seçilirse uygun ilk personel atanır. Atama kuralı **[Builder]**.
- **Saat dilimi:** Tüm zamanlar UTC olarak saklanır. Esnafın saat diliminde gösterilir.
- **Çakışma:** Aynı saate çift randevu veritabanı seviyesinde engellenir. Ödeme sürerken saat kısa süreliğine (yaklaşık 10 dk) rezerve tutulur.
- **Online görüşme [Karar]:** Esnafın sabit görüşme linki (Zoom/Meet) kullanılır. Esnaf Google hesabını bağladıysa her randevuya otomatik Meet linki oluşturulur.
- **Takvim senkronu (Google Takvim):** Esnafın takvimindeki dolu saatler müsaitlikten düşülür, randevular takvime yazılır. Önceliği §15'te.
- **Gelmedi işareti:** Esnaf randevuyu "gelmedi" olarak işaretleyebilir. Bu bilgi panelde gelmeme oranını besler.

## 9. WhatsApp

- **Bağlantı:**
  - Platform, Meta'da **Tech Provider** olarak onaylanacak. Başvuru geliştirmeyle paralel başlatılır.
  - Esnaf numarasını panelden **Embedded Signup (v4)** ile kendisi bağlar **[Karar]**.
  - **Coexistence** desteklenir: esnaf telefonundaki WhatsApp Business uygulamasını kullanmaya devam eder, aynı numara Cloud API'ye de bağlıdır.
- **Mesaj ücretleri:** Tech Provider modelinde Meta mesaj ücretlerini esnaf kendi hesabından öder. Müşteri yazdıktan sonraki 24 saat içinde verilen cevaplar ücretsizdir.
- **Platformun kendi numarası:** OTP doğrulama mesajları için kullanılır. Maliyeti platformundur.
- **İlk aşamada mesaj türleri (şablonlar):**
  - Randevu onayı
  - Hatırlatma (zamanı esnaf ayarlar, ör. 24 saat ve 2 saat önce)
  - İptal ve erteleme bildirimi
  - Dijital ürün teslimi
  - Paket bakiyesi bilgisi
  - Ödeme linki (esnafın elle gönderdiği)
  - Şablonlar dile göre ayrı ayrı oluşturulur.
- **WhatsApp'ı bağlı olmayan esnaf [Karar]:**
  - Başlangıç paketinde bildirimler sadece e-postayla gider.
  - Standart ve Profesyonel'de bildirimler platformun numarasından WhatsApp ile gider. Mesaj maliyeti pakete dahildir, ama aylık bir sınırı vardır. Sınır superadmin'den ayarlanır, başlangıç değeri **[Builder]**. Sınır aşılırsa e-postaya geçilir.
- **Kopan bağlantı:** Esnafın panelinde ve superadmin'de uyarı çıkar. Bu sürede bildirimler, bağlı olmayan esnaf için geçerli kurala göre gider.
- **Sonraki aşama (Profesyonel paket):** WhatsApp'tan sohbetle, yapay zekâ ile randevu alma. Müşteri "yarın 3'te boş musunuz?" yazar, randevu oluşur **[Öneri/Claude]**. Yapım sırası §15'te.

## 10. Ödeme

- **Sağlayıcı: iyzico pazaryeri [Karar].**
  - Alt üye tipleri: bireysel (TCKN + IBAN), şahıs şirketi, limited/anonim şirket. Böylece şirketi olmayan freelancer da satış yapabilir.
  - Esnafın payı iyzico tarafından otomatik olarak kendi IBAN'ına aktarılır.
  - Panelde "hesaba geçecek" ve "aktarıldı" tutarları ayrı görünür.
- **Ödeme katmanı sağlayıcıdan bağımsız kurulur [Öneri/Claude]:**
  - Uygulamanın geri kalanı tek bir ödeme arayüzünü görür. iyzico bu arayüzün ilk uygulamasıdır.
  - Sonra aynı arayüzle eklenecekler: PayTR, global taraf için Stripe Connect gibi sağlayıcılar.
  - Profesyonel paketteki "kendi ödeme altyapını bağla" seçeneği de bu arayüzü kullanır.
- **Kendi ödeme altyapısı (sadece Profesyonel) [Karar]:**
  - Esnaf kendi iyzico hesabının bilgilerini girer. İlk aşamada sadece iyzico, PayTR sonra.
  - Bu durumda para esnafın kendi hesabına gider ve platform kesinti almaz.
- **Kesinti [Karar]:** Paket oranı uygulanır, iyzico ücreti **dahildir**. Esnafa tek oran gösterilir.
- **Platform abonelik ücretleri:** Esnafın aylık veya yıllık paket ücreti platformun kendi iyzico hesabından, kayıtlı kartla otomatik tahsil edilir. Ödeme alınamazsa yeniden deneme yapılır. Belirli bir süre sonra hesap Başlangıç paketine düşürülür. Süre **[Builder]**.
- **Üyelik teklifleri (esnafın müşterisinden aylık otomatik tahsilat):** iyzico pazaryeri modeliyle kart saklama ve tekrarlı çekimin nasıl yapılacağı **doğrulanmalı**. Bkz. §17 Riskler.

## 11. Paketler

| | Başlangıç | Standart | Profesyonel |
|---|---|---|---|
| Aylık ücret (KDV dahil) | 0 ₺ | 299 ₺ | 799 ₺ |
| Kesinti (iyzico dahil) | %8 | %5 | %3 (kendi altyapısıyla %0) |
| Personel | 1 | 5'e kadar | Sınırsız |
| WhatsApp bildirimleri | ✓ | ✓ | ✓ |
| Seans paketi / dijital ürün | ✓ | ✓ | ✓ |
| Üyelik (aylık tahsilat) | – | ✓ | ✓ |
| Kendi alan adı, "bukla ile oluşturuldu" yazısı olmadan | – | ✓ | ✓ |
| Kendi ödeme altyapısı | – | – | ✓ |
| Yapay zekâ ile WhatsApp randevusu | – | – | ✓ (sonraki aşama) |

[Karar] Kullanıcı tabloyu onayladı.

- Yıllık ödemede 2 ay bedava **[Öneri/Claude]**.
- Ücretler, oranlar ve paket özellikleri superadmin panelinden değiştirilebilir.
- Her özelliğin hangi pakette açık olduğu tek bir yerde tanımlanır ve kodun her yerinde oradan kontrol edilir.
- Paket düşürüldüğünde esnafın veri kaybı yaşamaması gerekir. Örneğin fazla personel silinmez, pasif olur. Kurallar **[Builder]**.

## 12. Paneller

Görsel referans: `.superpowers/brainstorm/*/content/ekranlar-v1.html`. Panel 2 ve 3 onaylandı. Görünüm `docs/brand`a göre uygulanır **[Karar]**.

### Esnaf paneli (telefona kurulabilir web uygulaması, PWA [Karar])

- **Bugün:** Sayfa linki (kopyala / QR), dört gösterge (bugünkü randevu, bu ay kazanç, hesaba geçecek tutar, gelmeme oranı), günün akışı, son satışlar, WhatsApp durumu.
- **Takvim**, **Randevular**, **Müşteriler/Danışanlar** (geçmiş, paket bakiyesi, şifreli notlar).
- **Hizmet ve ürünler:** Dört teklif türünün tanımlandığı yer.
- **Sayfam:** Bio içeriği, linkler, görünüm, yorumlar.
- **Kazançlar:** Siparişler, kesintiler, aktarımlar, iadeler.
- **Ön muhasebe [Karar, kapsam Öneri/Claude]:**
  - Platform satışları otomatik olarak gelir kaydı olur.
  - Elle gelir ve gider girişi yapılabilir, kategori seçilir.
  - Aylık özet çıkarılır, mali müşavire Excel/PDF olarak gönderilebilir.
  - Esnaf adına e-arşiv fatura kesme (bir entegratör API'siyle) sonraki aşamada gelir.
- **WhatsApp:** Bağlantı, hatırlatma zamanları, şablon önizleme.
- **Ayarlar:** İşletme bilgileri, ödeme alma bilgileri (alt üye: TCKN/VKN, IBAN), iptal kuralları, personel, paket ve fatura bilgisi, dil.
- **İlk kurulum sihirbazı:** Meslek seçimi → ilk hizmet → çalışma saatleri → sayfa yayında. Ödeme bilgisi sonradan istenir.
- **Bildirim:** Yeni randevu ve satışta tarayıcı/PWA bildirimi.

### Superadmin paneli

- **Genel bakış:** Aktif esnaf sayısı, işlem hacmi, platform geliri (kesinti + abonelik), ücretliye geçiş oranı, paket dağılımı.
- **Esnaflar:** Listeleme ve arama, detay, askıya alma. Destek için esnafın panelini onun gözünden görüntüleme. Bu kayıt altına alınır.
- **Satıcı onayları:** iyzico alt üye başvurularının durumu (bekliyor / aktif / red ve sebebi).
- **Ödemeler ve kesintiler**, **Abonelikler**, **İadeler**, **Aktarımlar**.
- **WhatsApp bağlantıları:** Kopan bağlantılar ve şablon onay durumları.
- **Paketler ve fiyatlar** (§11), **Diller ve çeviriler**, **Yasal metin şablonları** (ülke ve dile göre).
- **Destek talepleri**, **Sistem kayıtları ve işlem geçmişi**.

## 13. Teknik mimari

- **Uygulama:** Laravel (güncel kararlı sürüm), PHP 8.x, tek kod tabanı (monolit) **[Karar]**.
- **Paneller:** Filament. Esnaf ve superadmin ayrı panellerdir, giriş ve yetkileri ayrıdır **[Öneri/Claude]**.
- **Herkese açık sayfalar:** Laravel Blade + Livewire/Alpine. Sunucuda oluşturulur, hızlı açılır ve SEO dostu olur. Telefon önceliklidir. Ön yüz kütüphanesinin seçimi **[Builder]**, ama ayrı bir ön yüz uygulaması kurulmaz.
- **Veritabanı:** PostgreSQL.
- **Çok kiracılı yapı:** Tek veritabanı, her tabloda `tenant_id` sütunu. İki katman koruma var:
  1. Laravel'de otomatik kiracı filtresi (global scope)
  2. Yedek katman olarak PostgreSQL satır seviyesi güvenliği (RLS)
- **Kuyruk ve zamanlayıcı:** Laravel kuyruğu veritabanı sürücüsüyle çalışır, başlangıçta Redis yoktur. Ölçek gerektirirse Redis eklenir. Hatırlatmalar, WhatsApp gönderimleri ve ödeme bildirimlerinin (webhook) işlenmesi kuyrukta, tekrar denemeli yürür.
- **Dosyalar:** S3 uyumlu depolama (Hetzner Object Storage). Dijital ürünler özel bucket'ta durur, süreli imzalı linkle verilir.
- **E-posta:** SMTP. Sağlayıcı **[Builder]**, değiştirilebilir olmalı.
- **Alan adları ve SSL:**
  - Cloudflare kullanılmaz **[Karar]**.
  - Esnaf alt alan adları ve kendi alan adları için web sunucusu sertifikayı ihtiyaç anında otomatik alır (ör. Caddy on-demand TLS). Kötüye kullanımı önlemek için sertifika ancak sistemde kayıtlı ve doğrulanmış alan adına verilir.
  - Coolify'ın varsayılan proxy'siyle mi, ayrı bir Caddy katmanıyla mı yapılacağı **[Builder]**.
- **Sunucu düzeni [Öneri/Claude]:**
  - Başlangıçta Hetzner'de iki sunucu: uygulama + kuyruk işçisi, ve PostgreSQL. Coolify ile yönetilir, her şey Docker içinde, sağlayıcı değiştirmek kolay.
  - **Yedekleme:** PostgreSQL için her gece tam yedek ve sürekli işlem günlüğü arşivi (anlık noktaya geri dönüş için). Yedekler Hetzner Storage Box'a ve ikinci bir konuma alınır. Geri yükleme düzenli olarak test edilir.
- **Çok dil ve global hazırlık [Karar]:**
  - Tüm arayüz metinleri çeviri dosyalarında. Ekranlarda sabit yazılmış metin olmaz. Önce TR, sonra EN.
  - Esnaf seviyesinde dil, para birimi, saat dilimi ve ülke ayarları. Tutarlar küçük birim (kuruş) cinsinden, para birimiyle birlikte saklanır.
  - Yasal metinler, vergi oranları ve ödeme sağlayıcısı ülkeye göre seçilebilir.
- **Güvenlik:**
  - Danışan notları ve ödeme sağlayıcı anahtarları uygulama seviyesinde şifrelenir (Laravel şifreli alanlar).
  - Giriş, OTP ve ödeme uçlarında istek sınırlaması (rate limit).
  - Superadmin ve esnaf sahibi için iki aşamalı doğrulama.
  - Gizli bilgiler `.env`'de durur ve git'e girmez.
- **Gözlem:** Hata takibi ve uygulama kayıtları. Araç seçimi **[Builder]**, mümkünse sunucuda barındırılan ya da değiştirilebilir bir araç.

## 14. KVKK uygulaması

- **Aydınlatma metinleri:** Platformun kendi metni ve esnaf adına oluşturulan müşteri aydınlatma metni.
- **Çerez tercihleri:** Esnaf sayfasında zorunlu çerezler dışında kayıtlı tercih yoksa izleme yapılmaz.
- **Veri saklama süreleri ve silme talepleri:** Müşteri, "Randevularım" üzerinden ya da esnafa başvurarak silme ve erişim talebinde bulunabilir.
- **Roller:** Esnaf, müşteri verisinin veri sorumlusudur. Platform veri işleyendir. Bu kullanım şartlarında ve veri işleme sözleşmesinde yazılır.
- **Yurt dışı aktarım:** Standart sözleşme ve KVKK'ya bildirim (§3).

## 15. Yapım sırası

Canlıya çıkış kapsamın tamamı hazır olduğunda yapılacak. Ama işler şu sırayla ilerler **[Öneri/Claude]**:

1. **Temel:**
   - Çok kiracılı veri modeli, giriş ve roller, çok dil altyapısı
   - Superadmin iskeleti
   - Paketler ve paket bazlı özellik açma sistemi
2. **Esnaf sayfası ve randevu motoru:**
   - Bio / Mağaza görünümleri, randevu penceresi
   - Müsaitlik hesabı, personel, çalışma saatleri
3. **Ödeme:**
   - Ödeme arayüzü ve iyzico pazaryeri (alt üye kaydı, tahsilat, kesinti, iade, aktarım)
   - Mesafeli satış sözleşmesi
   - Platform abonelik tahsilatı
4. **Müşteri akışı:**
   - OTP, "Randevularım", iptal ve erteleme
   - Seans paketleri, dijital dosya teslimi
5. **WhatsApp:**
   - Tech Provider entegrasyonu, Embedded Signup + coexistence
   - Şablonlar, hatırlatmalar
   - Meta başvurusu 1. adımla birlikte başlatılır.
6. **Esnaf paneli tamamı:**
   - Kazançlar, ön muhasebe, PWA, bildirimler, ilk kurulum sihirbazı
7. **Profesyonel ve Standart özellikleri:**
   - Kendi alan adı + otomatik SSL
   - Kendi iyzico hesabı
   - Üyelik (tekrarlı tahsilat)
   - Google Takvim/Meet bağlantısı
8. **KVKK ve yasal metinlerin tamamı, avukat kontrolü.**
9. **Sonraki aşama** (canlıdan sonra da olabilir): yapay zekâ ile WhatsApp randevusu, esnaf adına e-arşiv fatura, EN dili, PayTR.

## 16. Kararlaştırılan son sorular

1. **Ödemesiz randevu:** Her pakette açık **[Karar]**. Sonucu: Başlangıç paketinde sadece ödemesiz çalışan esnaf gelir getirmez. Bu esnafın ücretli pakete geçmesi paketin özellikleriyle (personel sayısı, WhatsApp bildirimi, kendi alan adı) sağlanacak. Superadmin'de "ödemesiz randevu oranı" izlenmeli.
2. **WhatsApp'ı bağlı olmayan esnafın bildirimleri:** Başlangıç'ta sadece e-posta. Standart ve Profesyonel'de platformun numarasından, aylık sınırla **[Karar]** (§9).

## 17. Riskler ve doğrulanacaklar

- **iyzico:**
  - Bireysel alt üye onay süreci ve reddedilme oranları.
  - Pazaryeri modelinde **tekrarlı çekim** (üyelik teklifleri) mümkün mü, nasıl çalışıyor?
  - Kesinti iyzico ücretini de kapsadığı için, platformun her pakette kârlı kalıp kalmadığı gerçek oranlarla hesaplanmalı.
- **Meta:** Tech Provider onayının süresi. Coexistence'ın Türkiye numaralarında çalıştığının test edilmesi. Şablon onayları.
- **Yasal:** Mesafeli satış ve aydınlatma metni şablonları avukata kontrol ettirilmeli. Platformun "aracı hizmet sağlayıcı" olarak yükümlülükleri (ETBİS vb.) netleştirilmeli.
- **Alan adı:** Otomatik SSL'in kötüye kullanımı ve Let's Encrypt kota sınırları.

## 18. Uygulayıcıya bırakılanlar

- Birincil adres yapısı (`bukla.app/{slug}` mi, `{slug}.bukla.app` mi), OTP hatırlama süresi
- "Farketmez" seçildiğinde personel atama kuralı
- Abonelik tahsilatı başarısız olduğunda yeniden deneme süresi
- Paket düşürüldüğünde hangi verinin pasife alınacağının ayrıntıları
- Ön yüz kütüphanesi ayrıntıları, e-posta sağlayıcısı, hata takip aracı
- Proxy ve SSL'in Coolify içinde nasıl kurulacağı

## 19. Marka kimliği

Kaynak: `docs/brand/`. Arayüz, metin ve tasarımla ilgili her işte önce `docs/brand/README.md` ve `docs/brand/MARKA-KITABI.md` okunur.

- **Ad:** Bukla. Metinde her zaman baş harfi büyük yazılır, logoda küçük harf ("bukla") kullanılır. Uygulama alanı `bukla.app`, tanıtım sitesi `getbukla.com`.
- **Token'lar:** Renk, boşluk, köşe, gölge ve yazı tipi değerleri `docs/brand/tokens.json` dosyasında tutulur. CSS değişkenleri bu dosyadan üretilir (`tokens.css`). Kodda bu değerler sabit yazılmaz.
- **Yazı tipleri:** Bricolage Grotesque (başlıklar) ve Plus Jakarta Sans (metin). İkisi de kendi sunucumuzdan sunulur. Google Fonts'a çalışma anında bağlanılmaz (KVKK).
- **Bileşenler:** `<x-bukla.*>` Blade bileşenleri. Kuralları `docs/brand/referans-bilesenler/` klasöründedir.
- **Ses ve ton:** "Sen" dili, kısa cümleler, düğmeler fiille başlar. Para "₺450" (sembol başta, kullanıcı kararı), saat "14.30" biçiminde yazılır.
