# Bukla kurulum ve açılış rehberi

Bu rehber şirket kurulduktan sonra sırayla uygulanır. Kod hazırdır; burada yalnızca hesap açma, sunucu kurma ve ayar girme adımları var.

Gizli değerler `~/.secrets/anahtarlar.env` dosyasından gelir. Hiçbiri bu rehbere, depoya ya da bir ekran görüntüsüne yazılmaz.

## 0. Hazırlık (hesaplar)

- Alan adları: `bukla.app` (uygulama ve esnaf alt alan adları) ve `getbukla.com` (tanıtım). İkisi de Cloudflare Registrar'da; DNS Cloudflare'de kalır. Uygulama trafiği Cloudflare proxy'sinden geçmez (kayıtlar "DNS only"); tanıtım sitesi Cloudflare Workers'ta.
- Google Workspace: `bukla.app` için kurumsal e-posta. Gönderim adresi için bir uygulama parolası alınır (2 adımlı doğrulama açık olmalı).
- Hetzner:
  - İki Cloud sunucu, aynı özel ağda (Network). Konum Almanya ya da Finlandiya; aydınlatma metinleri bunu söylüyor.
    - `bukla-app`: Coolify, uygulama, kuyruk, zamanlayıcı. En az 4 GB RAM.
    - `bukla-db`: PostgreSQL. En az 4 GB RAM. Disk, veritabanının en az iki katı artı WAL payı olur: aylık geri yükleme denemesi tam bir kopyayı aynı diske açar. Disk %80'i geçerse büyütülür.
  - Storage Box (yedek, 1. konum).
  - Object Storage, iki bucket:
    - `bukla-digital`: satılan dosyalar, özel.
    - `bukla-db-backup`: yedek, 2. konum.
  - Object Storage için bir erişim anahtarı (S3 key/secret).
- Meta (WhatsApp), iyzico canlı hesap, Google Cloud OAuth istemcisi: PROGRESS.md'deki "Kullanıcının işleri" listesi.

## 1. Coolify

1. `bukla-app` sunucusuna Coolify kurulur (resmî tek satırlık kurulum betiği).
2. Coolify'da proxy olarak **Caddy** seçilir. Esnafların kendi alan adlarına ihtiyaç anında sertifika almak için Caddy gerekir.
3. `bukla-db` sunucusu Coolify'a "uzak sunucu" olarak eklenir (SSH anahtarıyla).
4. Coolify'a GitHub bağlantısı eklenir (GitHub App, yalnızca `itsbykus/bukla` deposu).

## 2. Veritabanı (`bukla-db`)

1. Storage Box için bir SSH anahtarı üretilir ve Storage Box'a eklenir. Sunucuda `/root/.ssh/pgbackrest/` altına konur: `id_ed25519` ve `id_ed25519.pub`. Storage Box'ın host anahtarı da aynı klasöre alınır; pgBackRest host anahtarını sıkı denetler, bu dosya yoksa yedek ve WAL arşivi çalışmaz:
   `ssh-keyscan -p 23 <kullanıcı>.your-storagebox.de > /root/.ssh/pgbackrest/known_hosts`
   Klasördeki dosyaların sahibi 999 (konteynerdeki `postgres` kullanıcısı), izinleri 600 olur.
2. Coolify'da yeni kaynak açılır:
   - Tür: Docker Compose. Depo `itsbykus/bukla`, dal `main`. Compose yolu `/deploy/db/compose.yml`. Sunucu `bukla-db`.
3. Ortam değişkenleri girilir:
   - `DB_PRIVATE_IP`: `bukla-db`'nin özel ağ adresi. Port yalnızca bu adrese açılır, boşsa Compose başlamaz.
   - `POSTGRES_PASSWORD`, `APP_DB_PASSWORD`: iki ayrı uzun rastgele parola.
   - Storage Box: `PGBACKREST_REPO1_SFTP_HOST`, `PGBACKREST_REPO1_SFTP_HOST_USER`, `PGBACKREST_REPO1_PATH`.
   - Object Storage: `PGBACKREST_REPO2_S3_BUCKET`, `PGBACKREST_REPO2_S3_ENDPOINT` (ör. `fsn1.your-objectstorage.com`), `PGBACKREST_REPO2_S3_REGION` (ör. `fsn1`), `PGBACKREST_REPO2_S3_KEY`, `PGBACKREST_REPO2_S3_KEY_SECRET`.
   - Yedek şifreleri: `PGBACKREST_REPO1_CIPHER_PASS`, `PGBACKREST_REPO2_CIPHER_PASS`. Yedek, bu parolalar olmadan açılmaz. Parolalar anahtarlar.env'nin dışında, ikinci bir güvenli yerde de saklanır.
4. Deploy edilir. Sonra ilk yedek bir kez elle alınır ve iki repo kontrol edilir:
   `docker exec -u postgres <db-konteyneri> bukla-backup`
   Komut her repo için ayrı bir tam yedek alır ve `pgbackrest info` çıktısıyla biter. Çıktıda **iki repoda da** birer `full backup` görünmeli.
5. Coolify'da bu kaynağa iki zamanlanmış görev (Scheduled Task) eklenir. Kullanıcı `postgres` olur, saatler Europe/Istanbul:
   - `bukla-backup`: her gün 03:00 (`0 3 * * *`).
   - `bukla-restore-test "select max(created_at) from appointments"`: her ayın 1'i 05:00 (`0 5 1 * *`). Son yedeği ve sonraki WAL'i geçici bir kopyaya geri yükler, sorgunun sonucunu yazar, kopyayı siler. Çıkan zaman denemeden birkaç dakika öncesine yakın olmalı; gece yedeğinin saati çıkarsa WAL geri gelmiyor demektir. İkinci konumu denemek için görev `PGBACKREST_REPO=2` ortam değişkeniyle de eklenir (her ayın 15'i).
6. Coolify bildirimlerinde "Scheduled task failed" e-postası açılır. Yedek ya da geri yükleme denemesi başarısız olursa haber gelir.

WAL arşivi sürekli çalışır (`archive_command`, en geç 60 saniyede bir: `archive_timeout`). Sunucu kaybolursa en çok yaklaşık son bir dakikanın yazdıkları gider. Repo'lara uzun süre ulaşılamazsa WAL `pg_wal` klasöründe birikir ve diski doldurur; Coolify'da yedek görevi hatası bunun ilk işaretidir. Anlık noktaya dönmek gerekirse pgBackRest'in `--type=time --target="..."` seçenekleriyle geri yükleme yapılır. Bu iş yeni bir veri klasörüne, uygulama durdurulmuşken yapılır.

## 3. Uygulama (`bukla-app`)

1. Coolify'da yeni kaynak açılır:
   - Tür: Docker Compose. Depo `itsbykus/bukla`, dal `main`. Compose yolu `/deploy/app/compose.yml`. Sunucu `bukla-app`.
   - Otomatik deploy kapalı olur, deploy'u GitHub Actions tetikler (bölüm 7).
2. Ortam değişkenleri girilir. Tam liste `deploy/app/compose.yml`'de. Sabit değerler (sürücüler, `SESSION_DOMAIN` boş, `DIGITAL_DISK=s3`) dosyada yazılı; girilecek olanlar:
   - `APP_KEY`: `php artisan key:generate --show` çıktısı, bir kez üretilir ve hiç değişmez. Değişirse şifreli alanlar (danışan notları, ödeme anahtarları) okunamaz.
   - `APP_URL=https://bukla.app`
   - `DB_HOST`: `bukla-db`'nin özel ağ adresi. `DB_PASSWORD`: `APP_DB_PASSWORD` ile aynı.
   - E-posta (Google Workspace):
     - `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`
     - `MAIL_USERNAME`: Workspace adresi. `MAIL_PASSWORD`: uygulama parolası.
     - `MAIL_FROM_ADDRESS`: aynı adres ya da onun takma adı.
     - Günlük gönderim sınırı yaklaşık 2.000'dir. Aşılırsa yalnızca bu dört değer başka bir SMTP sağlayıcısına çevrilir.
   - S3: `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET=bukla-digital`, `AWS_ENDPOINT=https://fsn1.your-objectstorage.com`.
   - iyzico (canlı): `IYZICO_API_KEY`, `IYZICO_SECRET_KEY`, `IYZICO_MERCHANT_ID`.
   - WhatsApp: `WHATSAPP_*`. Google: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`.
   - e-Arşiv (esnafın kendi Paraşüt hesabı, Faz 10): `INVOICING_DRIVER=parasut`, `PARASUT_CLIENT_ID`, `PARASUT_CLIENT_SECRET`. Paraşüt geliştirici uygulamasında (devhub.parasut.com) yönlendirme adresi `https://bukla.app/panel/parasut/donus`.
   - Yapay zekâ ile WhatsApp randevusu (Faz 10, Profesyonel): `ASSISTANT_DRIVER=claude`, `ANTHROPIC_API_KEY` (Anthropic Console'dan, faturalandırma açık hesap).
   - PayTR: `PAYTR_TEST_MODE` boş kalır (canlıda test ödemesi kabul edilmez). Esnaf kendi PayTR mağaza panelinde Bildirim URL'ini `https://bukla.app/webhooks/paytr` yapar; ayar ekranı bunu ona söyler.
   - VAPID (panel bildirimleri): ilk deploy'dan önce bir kez üretilir. Geliştirme bilgisayarında `php artisan bukla:vapid --show` çalıştırılır (Windows'ta önce CLAUDE.md'deki `OPENSSL_CONF` ayarı). Çıkan iki satır `VAPID_PUBLIC_KEY` ve `VAPID_PRIVATE_KEY` olarak girilir, ayrıca `VAPID_SUBJECT=mailto:destek@bukla.app`. Anahtarlar bir daha değiştirilmez; değişirse bütün tarayıcılar bildirimi yeniden açmak zorunda kalır.
   - Yasal: avukat onayından sonra `LEGAL_DRAFT=false`, ayrıca `LEGAL_COMPANY_NAME`, `LEGAL_COMPANY_ADDRESS`, `LEGAL_COMPANY_EMAIL`.
   - `BUKLA_CUSTOM_DOMAIN_TARGET`: esnafa gösterilen CNAME hedefi, ör. `sites.bukla.app`.
   - `BUKLA_TLS_ASK_IPS`: Caddy proxy'nin uygulamaya ulaştığı Docker ağının alt ağı (CIDR), ör. `10.0.1.0/24`. Konteyner IP'si yeniden başlatmada değişir, alt ağ değişmez. Ağ, `docker network inspect <ağ>` ile bulunur: hem `coolify-proxy`'nin hem `app` konteynerinin bağlı olduğu ağ.
   - `SENTRY_LARAVEL_DSN`: 6. bölüm.
3. **Açılış denetimi:** `APP_ENV=production` iken konteyner başlarken `php artisan bukla:preflight` çalışır. Zorunlu bir ayar eksik, yer tutucu ya da deneme değerindeyse konteyner açılmaz ve log'da eksiklerin hepsi listelenir (ör. `LEGAL_DRAFT must be false`). Liste `app/Console/Commands/Preflight.php`'dedir; anahtarların doğru olup olmadığını değil, girilip girilmediğini denetler, doğruluğunu 9. bölümdeki smoke komutları dener. Bu durumda geçişler de çalışmaz. Eksikler tamamlanıp yeniden deploy edilir.
   - Avukat onayı gelmeden `LEGAL_DRAFT=false` yapılamadığı için üretim konteyneri açılmaz. Arada canlı anahtarlarla deneme yapmak gerekirse `APP_ENV=staging` ile açılır: denetim atlanır, site kimseye duyurulmaz.
4. Yalnızca `app` konteyneri veritabanı geçişlerini çalıştırır. `worker` kuyruğu, `scheduler` zamanlanmış işleri yürütür; hatırlatmalar 10 dakikada bir, saklama süresi temizliği her gün 04:00. Yüklenen görseller `storage-app` biriminde durur ve deploy'larda kaybolmaz. Bu birim de yedeklenir: Coolify'ın birim yedeği ya da Hetzner sunucu yedeği açılır.

## 4. Alan adları, DNS ve sertifika

1. DNS kayıtları (alan adının kayıt firmasında; Hetzner DNS de olur):
   - `bukla.app` → A → `bukla-app` genel IP'si
   - `*.bukla.app` → A → aynı IP (esnaf alt alan adları)
   - `getbukla.com` ve `www.getbukla.com` → A → aynı IP
   - `sites.bukla.app` → A → aynı IP (esnafın kendi alan adı bu ada CNAME verir)
   - E-posta için Google Workspace'in verdiği MX, SPF, DKIM ve DMARC kayıtları
2. Caddy'de ihtiyaç anında sertifika (on-demand TLS):
   - Coolify → Servers → `bukla-app` → Proxy → yapılandırma. Caddy global ayarına izin adresi eklenir. Caddy, yalnızca bu adres "ok" derse sertifika alır. Adres, kayıtlı ve doğrulanmış alan adına ve etkin esnafın alt alan adına "ok" der:
     ```
     on_demand_tls {
         ask http://<app-konteyneri>:8080/internal/tls-izni
     }
     ```
   - Uygulama kaynağında, `app` servisinin etiketlerine her alan adını karşılayan bir site bloğu eklenir: `https://` adresi, `tls { on_demand }` ve `reverse_proxy` ile 8080 portu. Coolify'ın Caddy etiket biçimiyle yazılır; Coolify sürümüne göre biçim değişebildiği için kurulumda denenir.
   - `bukla.app` ve `getbukla.com` için Coolify'ın normal alan adı alanı da kullanılabilir.
3. Deneme: `https://bukla.app/up` → 200. Bir deneme esnafın `https://<slug>.bukla.app` adresi ilk açılışta sertifika alır. Kayıtlı olmayan bir ad sertifika almamalı.

## 5. Bir kez çalışacak komutlar

Coolify'da `app` konteynerinin terminalinden:

1. `php artisan bukla:superadmin <e-posta>`: superadmin hesabı. Tek kullanımlık parola bir kez gösterilir. İlk girişte 2FA kurulur.
2. `php artisan db:seed --class=PlanSeeder`: paketler. Yalnızca boş veritabanında çalıştırılır; tekrar çalışırsa panelden değiştirilmiş fiyatları sıfırlar.
3. `php artisan bukla:billing-sync`: paket fiyatları için iyzico ödeme planları.
4. `php artisan bukla:whatsapp-platform-templates`: platform numarasının WhatsApp şablonları, her dil için ayrı (şu an TR ve EN). Meta her dili ayrı onaylar. Onaylanana kadar o dildeki mesajlar e-postaya düşer. Yeni bir dil eklenince komut yeniden çalıştırılır.

## 6. Hata takibi

Hatalar Sentry uyumlu bir sunucuya gider. `SENTRY_LARAVEL_DSN` boşsa hiçbir şey gönderilmez. Kişisel veri hiçbir zaman gönderilmez (`send_default_pii` kodda sabit `false`).

- Önerilen: GlitchTip, `bukla-app` üzerinde Coolify'ın hazır servisi olarak kurulur. Alt alan adı ör. `hata.bukla.app`. Veri yurt dışına çıkmaz.
- Sentry.io kullanılırsa veri ABD'ye gider. Bu yurt dışı aktarımdır: aydınlatma metnine eklenir ve avukata sorulur.

Uygulama logları `stderr`'e yazılır ve Coolify'da kaynağın "Logs" sekmesinde görünür.

## 7. GitHub → otomatik deploy

1. Coolify'da uygulama kaynağının Webhooks bölümünden deploy adresi alınır. Coolify → Keys & Tokens'tan "deploy" yetkili bir API anahtarı üretilir.
2. GitHub'da depo → Settings → Secrets and variables → Actions:
   - Variables: `COOLIFY_WEBHOOK_URL` = deploy adresi
   - Secrets: `COOLIFY_TOKEN` = API anahtarı
3. Bundan sonra `main`'e her push'ta GitHub Actions (`.github/workflows/ci.yml`) şunları yapar:
   - testler ve kod biçimi
   - imaj derlemesi ve açılış denemesi
   - yedekten geri yükleme denemesi
   Üçü de geçerse Coolify deploy'u tetiklenir. Biri kırmızıysa canlıya hiçbir şey çıkmaz.

## 8. Dış servislere verilecek adresler

- Meta (WhatsApp) webhook: `https://bukla.app/webhooks/whatsapp`. Doğrulama sırrı `WHATSAPP_WEBHOOK_VERIFY_TOKEN`.
- iyzico bildirim adresi: `https://bukla.app/webhooks/iyzico`. İmza denetimi compose'da açık (`IYZICO_WEBHOOK_SIGNATURE_REQUIRED=true`).
- Google OAuth yönlendirme adresi: `https://bukla.app/panel/google/donus`.

## 9. Açılış kontrol listesi

- [ ] Konteyner açıldı, yani `bukla:preflight` geçti. `https://bukla.app/up` → 200.
- [ ] `php artisan bukla:iyzico-smoke` (canlı anahtarla küçük bir deneme; çıktıdaki adımlar izlenir).
- [ ] `php artisan bukla:whatsapp-smoke +90...` (kendi numarana).
- [ ] `php artisan bukla:google-smoke <slug>` (Google'a bağlı bir deneme esnaf).
- [ ] Panel bildirimi gerçek telefonlarda: Android Chrome ve "Ana Ekrana Ekle" ile kurulmuş iPhone.
- [ ] Gerçek bir alan adıyla esnafın kendi alan adı: TXT doğrulaması, CNAME, sertifika.
- [ ] Deneme esnafla uçtan uca bir randevu: kapora, onay mesajı, hatırlatma, Randevularım.
- [ ] `bukla-restore-test "select max(created_at) from appointments"` iki repo için de (`PGBACKREST_REPO=1` ve `2`) elle çalıştırıldı; çıkan zaman güncel.
- [ ] Yasal metinler avukat onaylı. `LEGAL_DRAFT=false`, değişen metinlerin `config/legal.php` sürümü artırıldı.
- [ ] VERBİS, ETBİS, yurt dışı aktarım bildirimi (avukat).

## 10. Esnaf hesabını kapatma (destek talebiyle, elle)

Esnaf destek talebiyle hesabının kapatılmasını ister. Komut yok; superadmin panelinden yapılır:

1. Esnafın gelecekteki onaylı randevuları ve ödenmiş ama kullanılmamış paket ya da üyelikleri kontrol edilir. Varsa önce esnaf müşterilerine bildirir ve gereken iadeleri Kazançlar'dan yapar.
2. Superadmin → Esnaflar → esnaf → **Askıya al**. Sayfası kapanır, yeni randevu alınmaz.
3. Paket aboneliği iptal edilir; yenileme yapılmaz.
4. Esnafın WhatsApp bağlantısı kaldırılır.
5. Muhasebe kayıtları 10 yıl saklanır (`config/legal.php` → `retention.accounting_years`). Müşteriler bu sürede KVKK taleplerini Randevularım'dan iletmeye devam edebilir.
6. Destek talebine yapılanlar yazılır ve talep kapatılır. İşlem geçmişi zaten kayıt tutar.
