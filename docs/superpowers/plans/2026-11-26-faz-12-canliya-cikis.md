# Faz 12: Canlıya çıkış — Uygulama planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans (önerilen; adımların çoğu sırayla ve dış hesaplarla yapılır) or superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Şirket kurulduktan sonra Bukla'yı Hetzner'de açmak. Dış servislerin (iyzico, Meta, Google, Paraşüt, PayTR, Anthropic) gerçek davranışını doğrulamak, farklı çıkanları kodda düzeltmek ve `APP_ENV=production` ile ilk esnafa açmak.

**Architecture:** Yeni modül yok. Sıra şöyle:
1. Altyapı `docs/deploy/KURULUM.md`'ye göre kurulur.
2. Uygulama önce `APP_ENV=staging` ile açılır. Bu modda açılış denetimi (`bukla:preflight`) atlanır, site duyurulmaz.
3. Her dış servis kendi smoke komutuyla ya da elle denenir.
4. Avukat onayıyla `LEGAL_DRAFT=false` → `APP_ENV=production` → açılış.

Gerçek yanıt koddaki varsayımdan farklı çıkarsa kural şu: yanıt kişisel veriden arındırılıp test sabitine konur, test kırmızıya düşer, kod düzeltilir, test yeşile döner, commit atılır.

**Tech Stack:** Hetzner Cloud + Storage Box + Object Storage, Coolify (Caddy), PostgreSQL 17 + pgBackRest, GitHub Actions, GlitchTip, Laravel, Pest.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§13 altyapı, §14 KVKK). Uygulama rehberi: `docs/deploy/KURULUM.md`. Açık doğrulama listelerinin kaynağı: `docs/superpowers/PROGRESS.md` "Notlar".

## Global Constraints

- **Para harcayan ya da dışarıya görünen her adımdan önce kullanıcıya sorulur.** Sunucu açmak, alan adı ve DNS değiştirmek, Meta'ya şablon göndermek, gerçek kartla ödemek, push ve deploy bunlara dahildir. Bir onay yalnızca kendi adımını kapsar.
- Gizli değerler: `~/.secrets/anahtarlar.env` okunmaz ve yazdırılmaz. Gerekenler komutla aktarılır (ör. `grep '^IYZICO_' ~/.secrets/anahtarlar.env`), Coolify'a da Coolify API'siyle girilir. Değerler sohbete, log'a, commit'e ve ekran görüntüsüne girmez.
- SSH anahtarı: `~/.ssh/id_ed25519` (içeriği okunmaz). Hetzner için `HCLOUD_TOKEN`, Coolify için `COOLIFY_*`.
- n8n, Supabase ve Cloudflare kullanılmaz.
- Testler `php artisan test` ile çalışır; `--env=testing` kullanılmaz.
- Her kod düzeltmesi `main`'e push edilir. Deploy, CI yeşilse Coolify webhook'uyla kendiliğinden çıkar (Task 2'den sonra).
- Gerçek yanıtlardan alınan test sabitlerinde telefon, ad, e-posta, kart, token ve VKN gibi değerler uydurma değerlerle değiştirilir.

## Ön koşullar (kullanıcının işleri)

Her görev yalnızca kendi ön koşulu tamamsa başlar. Ön koşulu eksik görev atlanır, sonraki görevlere geçilir.

| Görev | Gerekenler (anahtarlar.env'ye girilecek adlar) |
|---|---|
| 1–3 | Şirket; `bukla.app` ve `getbukla.com` alan adları; Hetzner hesabı (`HCLOUD_TOKEN`); Google Workspace + uygulama parolası (`MAIL_USERNAME`, `MAIL_PASSWORD`) |
| 4 | iyzico pazaryeri başvurusu onaylı, sandbox ve canlı anahtarlar (`IYZICO_API_KEY`, `IYZICO_SECRET_KEY`, `IYZICO_MERCHANT_ID`); pazaryeri + Abonelik eklentisi açık |
| 5 | Meta Business doğrulaması + Tech Provider; `WHATSAPP_APP_ID`, `WHATSAPP_APP_SECRET`, `WHATSAPP_CONFIG_ID`, `WHATSAPP_WEBHOOK_VERIFY_TOKEN`, `WHATSAPP_PLATFORM_WABA_ID`, `WHATSAPP_PLATFORM_PHONE_NUMBER_ID`, `WHATSAPP_PLATFORM_TOKEN` |
| 6 | Google Cloud OAuth istemcisi + uygulama doğrulaması (haftalar sürebilir); `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` |
| 7 | Paraşüt geliştirici uygulaması (staging ve canlı); `PARASUT_CLIENT_ID`, `PARASUT_CLIENT_SECRET` |
| 8 | PayTR test mağazası (bir deneme esnafın) |
| 9 | Anthropic Console hesabı + faturalandırma; `ANTHROPIC_API_KEY` |
| 10 | Avukat onaylı yasal metinler; VERBİS, ETBİS, yurt dışı aktarım bildirimi; şirket bilgileri (`LEGAL_COMPANY_NAME`, `LEGAL_COMPANY_ADDRESS`, `LEGAL_COMPANY_EMAIL`) |

## Review Focus

1. **Para birimi ve tutar biçimi.** iyzico'nun `iyziCommissionFee`'si, PayTR Durum Sorgu tutarı ve Paraşüt'ün `unit_price`'ı koddaki varsayımdan farklıysa esnafın kazancı ya da faturası kuruş kuruş yanlış çıkar. Her biri gerçek yanıtla karşılaştırılır (Task 4, 7, 8).
2. **Webhook'ların gerçekten gelmesi.** İmza, adres ve olay adları gerçek yükle denenir. Gelmeyen bir webhook ödemenin "beklemede" kalması ya da kopan bağlantının fark edilmemesi demektir (Task 4, 5, 8).
3. **Yedekten geri dönüş.** İki repodan da geri yükleme denenir ve dönen zaman güncel olmalı. Yedek alınıyor görünüp geri yüklenemiyorsa ilk arızada veri gider (Task 1).
4. **Kendi alan adı sertifikası.** Kayıtlı olmayan bir ad sertifika almamalı, kayıtlı ve doğrulanmış ad ilk açılışta almalı (Task 2).
5. **Taslak metinle sipariş.** `LEGAL_DRAFT=true` iken gerçek müşteri siparişi alınmaz. Sözleşme kopyasında "TASLAK" kalıcı olur, bu yüzden açılış Task 10'dan sonradır.

---

### Task 0: Faz başı kontrolü

- [ ] PROGRESS.md "Kullanıcının işleri" listesiyle yukarıdaki ön koşul tablosu karşılaştırılır. Hangi görevlerin başlayabileceği kullanıcıya yazılır.
- [ ] **Karar (kullanıcıya sorulur):** `COOLIFY_*` değişkenleri zaten var olan bir Coolify kurulumunu mu gösteriyor? Bukla yeni iki sunucuya mı (KURULUM'un varsayımı), yoksa var olan Coolify'a uzak sunucu olarak mı bağlanacak? Cevap PROGRESS "Notlar"a yazılır.
- [ ] `git pull`, `php artisan test` yeşil, `composer audit` temiz.

### Task 1: Sunucular, veritabanı ve yedek (KURULUM §0–2)

**Files (kod değişikliği):**
- Modify: `Dockerfile:18`. Taban imaj etiketi sabitlenir: `serversideup/php:8.4-fpm-nginx` yerine o günkü sürüm (ör. `serversideup/php:8.4-v5.x.y-fpm-nginx`; etiket Docker Hub'dan bakılır).
- Modify: `deploy/db/Dockerfile:17`. pgBackRest'e `archive-push-queue-max` eklenir (`--archive-push-queue-max=4GiB` ya da `pgbackrest.conf`'ta). Repo'lara uzun süre ulaşılamazsa WAL diski doldurmaz, eski WAL bırakılır.
- Modify: `deploy/db/ci-backup-test.sh`, ancak yeni ayar CI denemesini bozarsa.

- [ ] **Step 1:** İki kod değişikliği yapılır. Push edilir, CI'da imaj ve yedek denemesi yeşil.
- [ ] **Step 2 (onay):** Hetzner: iki Cloud sunucu (`bukla-app`, `bukla-db`, en az 4 GB, aynı özel ağ, DE/FI), Storage Box, Object Storage (`bukla-digital`, `bukla-db-backup`) ve S3 anahtarı açılır. Kimin açacağı (kullanıcı ya da Claude `HCLOUD_TOKEN` ile) adım başında sorulur.
- [ ] **Step 3:** Coolify kurulur ya da var olana bağlanır (Task 0 kararı). Proxy Caddy, `bukla-db` uzak sunucu, GitHub App yalnızca `itsbykus/bukla`.
- [ ] **Step 4:** KURULUM §2: Storage Box SSH anahtarı, `known_hosts`, izinler (999, 600), veritabanı kaynağı ve ortam değişkenleri. Yedek şifreleri ikinci bir güvenli yerde de saklanır (kullanıcı onaylar).
- [ ] **Step 5:** `docker exec -u postgres <db> bukla-backup`. Beklenen: `pgbackrest info`'da **iki repoda da** `full backup`.
- [ ] **Step 6:** Zamanlanmış görevler (03:00 yedek, ayın 1'i ve 15'i geri yükleme denemesi) ve "Scheduled task failed" e-postası kurulur.
- [ ] **Step 7:** `bukla-restore-test "select max(created_at) from appointments"` hem `PGBACKREST_REPO=1` hem `2` ile çalıştırılır. Beklenen: komut başarılı biter. Boş veritabanında sonuç `NULL` olabilir; asıl karşılaştırma Task 11'de veriyle yapılır.
- [ ] **Step 8:** PROGRESS "Faz 9 açık iş" satırından denenenler silinir (Storage Box SFTP, S3 reposu, taban imaj etiketi, `archive-push-queue-max`). Commit ve push.

### Task 2: Uygulama staging'de, DNS, sertifika, otomatik deploy (KURULUM §3–4, §7)

- [ ] **Step 1:** Uygulama kaynağı ve ortam değişkenleri KURULUM §3.2'ye göre girilir. `deploy/app/compose.yml`'deki sabit sürücüler (`OTP_DRIVER=whatsapp`, `GOOGLE_DRIVER=google` vb.) olduğu gibi kalır. Henüz olmayan servislerin anahtarları boş kalır ve o servis kendi görevine kadar denenmez. Bu arada OTP gerektiren akışlar (müşteri doğrulaması) çalışmaz; Task 5'ten önce yalnızca panel ve altyapı denenir. `APP_ENV=staging`. `APP_KEY` bir kez üretilir ve ikinci bir güvenli yerde saklanır. VAPID bir kez üretilir (`bukla:vapid --show`).
- [ ] **Step 2 (onay):** DNS kayıtları girilir: `bukla.app`, `*.bukla.app`, `sites.bukla.app`, `getbukla.com`, `www`, Workspace MX/SPF/DKIM/DMARC.
- [ ] **Step 3:** Caddy on-demand TLS (`ask` → `/internal/tls-izni`), `BUKLA_TLS_ASK_IPS` (`docker network inspect` ile bulunan alt ağ), app servisinin site bloğu etiketleri.
- [ ] **Step 4:** Doğrulama:
  - `curl -s -o /dev/null -w '%{http_code}' https://bukla.app/up` → `200`.
  - Deneme esnafın `https://<slug>.bukla.app` adresi sertifika alır.
  - `https://kayitsiz-ad.bukla.app` ya da rastgele bir ad sertifika almaz (TLS hatası).
- [ ] **Step 5:** `php artisan bukla:superadmin <e-posta>`, `db:seed --class=PlanSeeder` (boş veritabanında bir kez), ilk girişte 2FA.
- [ ] **Step 6:** GitHub `COOLIFY_WEBHOOK_URL` (variable) ve `COOLIFY_TOKEN` (secret) girilir. Boş bir commit push edilir; CI yeşil olunca Coolify deploy'u başlar. Beklenen: Coolify'da yeni deploy görünür.
- [ ] **Step 7:** E-posta: superadmin'e parola sıfırlama e-postası gönderilir. Beklenen: gelen kutusuna düşer, spam'e düşmez, SPF/DKIM `pass`.
- [ ] **Step 8:** Kendi alan adı (kullanıcının bir alan adıyla): esnaf panelinde TXT doğrulaması → CNAME `sites.bukla.app` → ilk açılışta sertifika. PROGRESS Faz 7 açık işinden bu satır silinir.

### Task 3: Hata takibi (KURULUM §6)

- [ ] **Step 1:** GlitchTip Coolify servisi olarak kurulur (`hata.bukla.app`), proje açılır, `SENTRY_LARAVEL_DSN` girilir.
- [ ] **Step 2:** `php artisan tinker --execute='report(new RuntimeException("glitchtip deneme"));'`. Beklenen: hata GlitchTip'te görünür; istek gövdesinde ya da kullanıcı alanında kişisel veri yoktur.

### Task 4: iyzico (sandbox, sonra canlı)

Doğrulanacaklar (PROGRESS, Faz 3 ve 7):
- form sonucunda `paymentTransactionId`
- reddedilen kartın yanıt biçimi
- onaylanmış kalemin iadesi
- `iyziCommissionFee` birimi
- Abonelik eklentisi; fiyat planı ve abonelik yanıtlarının biçimi
- aynı üründe paket değiştirme
- yeniden denemenin aynı `orderReferenceCode`'u kullanması
- iyzico form JS'inin pencere içinde çalışması
- pazaryeri olmayan (esnafın kendi) hesapta sepet kalemi alanları
- BIN sorgusunun yanlış anahtara verdiği hata biçimi
- webhook imzası

- [ ] **Step 1:** Sandbox anahtarlarıyla `php artisan bukla:iyzico-smoke`. Çıktıdaki adımlar izlenir (ödeme, `--token=` ile ikinci çalıştırma). Her madde karşılaştırılır ve sonuç bu plana not edilir.
- [ ] **Step 2:** Farklı çıkan her madde için: yanıt `tests/Fixtures/iyzico/`'ya (arındırılmış) konur, `tests/Feature/Iyzico*Test.php`'de kırmızı test yazılır, düzeltilir, yeşile döner, commit atılır.
- [ ] **Step 3:** Deneme esnafla tarayıcıda kaporalı randevu, iade ve paket satın alma; Kazançlar'da kesinti ve kalan tutar doğru.
- [ ] **Step 4:** iyzico panelinde bildirim adresi `https://bukla.app/webhooks/iyzico`. Bir ödeme olayı geldiğinde imza denetimi geçer (log'da 401 yok).
- [ ] **Step 5:** `php artisan bukla:billing-sync` (önce sandbox).
- [ ] **Step 6 (onay):** Canlı anahtarlar girilir. Gerçek kartla küçük bir tutar ödenir ve iade edilir. Canlıda `bukla:billing-sync`.
- [ ] **Step 7:** Kullanıcıya iyzico'dan gelen cevaplar sorulur (kayıtlı kartla alt üye kırılımlı tekrarlı çekim, gerçek oranlar). "Karar bekleyen: küçük kaporalarda %3 kesinti iyzico ücretinin altında kalabilir" maddesi gerçek oranla kullanıcıya sunulur ve kararı PROGRESS'e yazılır.
- [ ] **Step 8:** PROGRESS'ten doğrulanan maddeler silinir. Commit ve push.

### Task 5: WhatsApp (Meta)

Doğrulanacaklar (PROGRESS, Faz 5 ve 10):
- coexistence olayında `phone_number_id`
- güncel Graph sürümü
- şablon gövdesinde URL
- "şablon zaten var" hata kodu
- bağlantıyı koparan hata kodları
- `account_update` olay adları
- dil kodu `en` mi `en_US` mi
- şablon olayında `message_template_language` alanı
- TR ve EN şablon gövdelerinin değişkenle bitmesi (Meta reddedebilir)
- gelen mesaj türleri (`reaction`, `unsupported` vb.)
- coexistence'ta esnafın uygulamadan yazdığı mesajın (echo) görünmemesi

- [ ] **Step 1:** Meta uygulamasında webhook `https://bukla.app/webhooks/whatsapp` + doğrulama sırrı. Beklenen: Meta doğrulaması geçer.
- [ ] **Step 2 (onay):** `php artisan bukla:whatsapp-platform-templates`. Beklenen: TR ve EN şablonları Meta'ya gider. Reddedilen olursa gövde düzeltilir (`lang/*/whatsapp.php`), testler güncellenir, yeniden gönderilir.
- [ ] **Step 3:** `php artisan bukla:whatsapp-smoke +90...` (kullanıcının numarası). Çıktıdaki listeyle yukarıdaki maddeler karşılaştırılır.
- [ ] **Step 4:** Deneme esnafla Embedded Signup + coexistence bağlantısı; onay, hatırlatma, iptal ve OTP mesajları telefona gelir. `OTP_DRIVER=whatsapp`.
- [ ] **Step 5:** Farklı çıkanlar Task 4 Step 2'deki kuralla düzeltilir (`tests/Fixtures/whatsapp/`).
- [ ] **Step 6:** PROGRESS'ten doğrulananlar silinir. Commit ve push.

### Task 6: Google Takvim

- [ ] **Step 1:** OAuth istemcisi, yönlendirme adresi `https://bukla.app/panel/google/donus`. `GOOGLE_DRIVER=google`.
- [ ] **Step 2:** Deneme personel takvimini bağlar. `php artisan bukla:google-smoke <slug>`. Beklenen: meşgul saatler okunur, etkinlik yazılır ve silinir, çevrimiçi randevuda Meet linki oluşur.
- [ ] **Step 3:** Uygulama doğrulaması bitmemişse (hassas kapsam) yalnızca test kullanıcılarıyla açık kalır; bu durum PROGRESS'e yazılır.
- [ ] **Step 4:** Farklı çıkanlar düzeltilir, PROGRESS güncellenir, commit atılır.

### Task 7: Paraşüt e-arşiv (önce staging)

Doğrulanacaklar (PROGRESS, Faz 10 e-arşiv):
- `unit_price` KDV hariç mi
- `POST /e_archives` ilişki alanı
- `internet_sale` alanları
- tekrar kullanılan dış referans anahtarında 422 yanıtındaki `meta.sales_invoice_id`'nin yeri
- e-arşivin müşteriye e-postayla gidip gitmediği
- 11111111111 ile kişi kaydı
- `GET /me`'de şirket adı
- birden çok şirketi olan kullanıcı
- KDV yuvarlaması: ₺999,99, %20 → toplam müşterinin ödediğine eşit mi

- [ ] **Step 1:** `config/invoicing.php` adresleri bugün sabit. `parasut.auth_url`, `token_url` ve `api_url` için `env('PARASUT_ID_URL', 'https://id.parasut.com')` ve `env('PARASUT_API_URL', 'https://api.parasut.com/v4')` eklenir (yollar `/realms/parasut/protocol/openid-connect/...` aynı kalır). Var olan `ParasutProviderTest` varsayılanla yeşil kalır. `.env.example`'a iki ad eklenir. Staging'de `PARASUT_ID_URL=https://id-staging.parasut.com` ve staging API adresi (Paraşüt belgesinden) girilir.
- [ ] **Step 2:** Deneme esnaf Paraşüt'ü bağlar. ₺999,99'luk paket satılır, fatura kesilir. Paraşüt'te tutar, KDV ve toplam kontrol edilir.
- [ ] **Step 3:** Aynı sipariş için iş yeniden çalıştırılır. Beklenen: ikinci satış faturası açılmaz.
- [ ] **Step 4:** Farklı çıkanlar düzeltilir (`tests/Fixtures/parasut/`, `ParasutProviderTest`, `IssueInvoiceTest`).
- [ ] **Step 5:** Canlı adreslere dönülür, PROGRESS güncellenir, commit atılır.

### Task 8: PayTR

Doğrulanacaklar (PROGRESS, Faz 10 PayTR):
- iFrame'in ok/fail yönlendirmesi iFrame içinde mi üst pencerede mi
- Durum Sorgu tutar biçimi
- `test_mode` ve `returns` alanları
- uydurma sipariş numarasıyla 004
- iade yanıtında `reference_no`
- Bildirim URL'i

- [ ] **Step 1:** Deneme esnaf PayTR test mağazasını girer (`PAYTR_TEST_MODE` yalnızca staging'de açık). Bildirim URL'i `https://bukla.app/webhooks/paytr`.
- [ ] **Step 2:** Test kartıyla ödeme, bildirim, iade. Her madde karşılaştırılır.
- [ ] **Step 3:** Farklı çıkanlar düzeltilir, PROGRESS güncellenir, commit atılır. Canlıda `PAYTR_TEST_MODE` boş.

### Task 9: Yapay zekâ ile WhatsApp randevusu

- [ ] **Step 1:** `ASSISTANT_DRIVER=claude`, `ANTHROPIC_API_KEY`. Deneme Profesyonel esnafta asistan açılır (Task 5 sonrası).
- [ ] **Step 2:** Kullanıcının telefonundan 5 senaryo: boş saat sorma, ödemesiz randevu, ödemeli hizmette link, anlaşılmayan istek (esnafa devir), sesli mesaj. Beklenen: hepsinde doğru araç kullanılır ve yanıt Türkçe, kısa ve doğrudur.
- [ ] **Step 3:** Maliyet: bir konuşmanın `usage` değerleri (girdi, çıktı, `cache_read_input_tokens`) log'dan okunur. Konuşma başı yaklaşık maliyet kullanıcıya söylenir; önbellek isabeti sıfırsa sistem istemi düzeni düzeltilir.
- [ ] **Step 4:** Echo sorunu (esnaf uygulamadan yazarken asistanın da yanıt vermesi) gerçekte görülürse kullanıcıya seçenek sunulur. Bu yeni bir iştir, bu fazda yapılmaz.

### Task 10: Yasal metinler ve KVKK

- [ ] **Step 1:** Avukattan gelen metinler `resources/views/legal/tr/tr/`'ye işlenir. Değişen her metnin `config/legal.php` sürümü o günün tarihine çekilir. Gerekirse İngilizce çeviriler `resources/views/legal/tr/en/`'e konur ve "yalnızca Türkçe" notu kaldırılır.
- [ ] **Step 2:** Avukat yapay zekâ (Anthropic, ABD) ve hata takibi alıcılarını onayladıysa aydınlatma metnine işlenir.
- [ ] **Step 3:** `php artisan test --filter="Legal|Consent|Privacy"` yeşil. Commit ve push.
- [ ] **Step 4:** Coolify'da `LEGAL_COMPANY_*` doldurulur, `LEGAL_DRAFT=false` yapılır.
- [ ] **Step 5:** VERBİS, ETBİS ve yurt dışı aktarım bildiriminin yapıldığı kullanıcıdan teyit alınır.

### Task 10b: getbukla.com bekleme listesinin devri

Tanıtım sitesi: `site/`, tasarım `docs/superpowers/specs/2026-12-23-getbukla-tanitim-sitesi-design.md`. Ayrılan adresler D1 `getbukla` veritabanında (`reservations`: slug, email, consent_version, consented_at, created_at).

- [ ] **Step 1:** Uygulamaya `slug_reservations` tablosu (slug benzersiz, email, reserved_at, notified_at, expires_at) ve onu dolduran içe aktarma komutu (`bukla:import-reservations <dosya>`); kayıt formu ayrılmış bir adı yalnızca aynı e-postayla kayıt olana verir (`SlugGenerator::isAvailable` ve `RegisterTenant`). Testlerle.
- [ ] **Step 2:** `cd site && npx wrangler d1 export getbukla --remote --table reservations --output reservations.sql` (dosya git dışı, iş bitince silinir); içe aktarılır.
- [ ] **Step 3:** Açılış e-postası herkese uygulamanın e-posta ayarıyla gider; `expires_at` = gönderim + 14 gün. Süresi dolan ayırmalar zamanlanmış görevle silinir.
- [ ] **Step 4:** Bekleme listesi formu kapatılır (site metni "Bukla açıldı" + kayıt linki); `bukla.app` → `getbukla.com` yönlendirme kuralı ve geçici `AAAA 100::` kayıtları (`bukla.app`, `www.bukla.app`) silinir; D1 kayıtları aktarım doğrulanınca silinir (aydınlatma metnindeki saklama süresi).
- [ ] **Step 5:** Sitedeki aydınlatma metni ve veri sorumlusu bilgileri şirket bilgileriyle güncellenir.

### Task 11: Açılış

- [ ] **Step 1 (onay):** `APP_ENV=production`. Beklenen: konteyner açılır, yani `bukla:preflight` geçti. Geçmezse log'daki eksikler tamamlanır.
- [ ] **Step 2:** KURULUM §9 açılış kontrol listesi baştan sona işaretlenir. Bunlara dahil:
  - gerçek telefonlarda panel bildirimi (Android Chrome ve "Ana Ekrana Ekle" ile kurulmuş iPhone),
  - deneme esnafla uçtan uca randevu (kapora, onay mesajı, hatırlatma, Randevularım),
  - iki repodan geri yükleme denemesi. Bu kez veriyle; dönen zaman birkaç dakika öncesine yakın olmalı.
- [ ] **Step 3:** Deneme verisi silinir ya da deneme esnafları askıya alınır. Superadmin dışında deneme hesabı kalmaz.
- [ ] **Step 4:** Sıradaki sürüm etiketi (ilk canlı sürüm; `v1.2.0` canlı öncesi son sürümdü), push.
- [ ] **Step 5:** PROGRESS: Faz 12 "tamamlandı", "Kullanıcının işleri" ve açık iş satırlarından kapananlar silinir, kalanlar yazılır. Yol haritasına satır eklenir. `git tag faz-12-tamam`, push.
- [ ] **Step 6:** Kullanıcıya özet ve **DUR**.
