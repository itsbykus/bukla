# Faz 9: Yayın Hazırlığı Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Sistem kuruluma hazırdır. Şirket kurulunca sunucu açılır, ayarlar girilir ve tek seferde yayına çıkılır. Bu fazda sunucu, alan adı ve e-posta hesabı **açılmaz** (kullanıcı kararı 2026-11-25). Fazın sonunda:
- Uygulama Docker imajı olarak derlenir. Uygulama, kuyruk işçisi ve zamanlayıcı aynı imajdan çalışır.
- PostgreSQL imajı her gece tam yedek alır, işlem günlüğünü (WAL) sürekli arşivler ve geri yüklemeyi kendisi dener.
- Üretimde eksik ya da yer tutucu bir ayar kalırsa konteyner açılmaz ve bütün eksikleri listeler (`bukla:preflight`).
- Kod özel GitHub deposundadır (`ornek-hesap/Bukla`). GitHub Actions şunları yapar: testler, imaj derlemesi, yedekten geri yükleme denemesi. Deploy adımı Coolify webhook'u tanımlanınca kendiliğinden açılır. `v1.0.0` etiketi atılır.
- Kurulum ve açılış rehberi Türkçe yazılır.

**Architecture:**
- Uygulama imajı `serversideup/php:8.4-fpm-nginx` tabanlıdır (PHP-FPM; Faz 1 M1 değişmezi). Ön yüz dosyaları çok aşamalı derlemede Node ile üretilir. `deploy/app/compose.yml` Coolify'ın "Docker Compose" türüyle çalışır: `app` (web, geçişleri o çalıştırır), `worker` (`queue:work`), `scheduler` (`schedule:work`). Yüklenen herkese açık görseller (`storage/app`) kalıcı bir birimde durur. Satılan dijital dosyalar S3'tedir (Hetzner Object Storage).
- Veritabanı imajı `postgres:17` ile pgBackRest'tir (`deploy/db/`). Bütün yedek ayarları ortam değişkenidir (`PGBACKREST_*`). Canlıda repo1 Hetzner Storage Box (SFTP), repo2 Hetzner Object Storage (S3) olur. CI'da `posix` (yerel klasör) repo kullanılır. Gece yedeği ve aylık geri yükleme denemesi Coolify'ın zamanlanmış görevleriyle, konteyner içindeki iki betikle çalışır: `bukla-backup`, `bukla-restore-test`.
- Hata takibi `sentry/sentry-laravel` ile yapılır. DSN boşsa hiçbir şey gönderilmez. Adres Sentry uyumlu herhangi bir sunucu olabilir; önerilen, kendi sunucumuzdaki GlitchTip'tir (KVKK: veri yurt dışına çıkmaz). Kayıtlar `stderr`'e yazılır ve Coolify'da görünür.
- `bukla:preflight` bütün üretim koşullarını tek seferde denetler. İmajın başlangıç betiği bunu yalnızca `APP_ENV=production` iken, geçişlerden önce çalıştırır.

**Tech Stack:** Laravel 13, PostgreSQL 17, Filament 5, Pest 4, Docker, serversideup/php, pgBackRest, GitHub Actions, Coolify v4. Yeni Composer paketleri: `league/flysystem-aws-s3-v3`, `sentry/sentry-laravel`.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§13 teknik mimari: sunucu düzeni, yedekleme, dosyalar, e-posta, alan adları/SSL, gözlem). Yol haritası Faz 9 satırı ve "Faz N'den sonraki fazlara devredilenler" içindeki Faz 9 maddeleri.

## Global Constraints

- Faz 1–8'in kısıtları geçerli: metinler `lang/tr`'de; gizli değerler hiçbir dosyaya, loga ya da CI çıktısına yazılmaz; `.env` git'e ve imaja girmez.
- **Bu fazda yapılmayanlar (kullanıcı kararı 2026-11-25):** Hetzner sunucusu açmak, DNS kaydı girmek, SMTP hesabı açmak, Coolify kurmak, canlı anahtar girmek. Bunlar şirket kurulumundan sonra `docs/deploy/KURULUM.md`'ye göre yapılır.
- **E-posta:** Sağlayıcı Google Workspace olacak (kullanıcı kararı). Kodda yalnızca Laravel'in SMTP ayarları var. Rehbere `smtp.gmail.com:587` ile uygulama parolası yazılır. Üretimde `MAIL_MAILER` değeri `log` ya da `array` olamaz.
- **GitHub:** Depo `https://github.com/ornek-hesap/Bukla.git` (özel, boş; kullanıcı verdi). İlk push Task 6'da yapılır ve **push'tan hemen önce kullanıcıdan ayrıca onay alınır**. Dal `main`. Etiket `v1.0.0`, CI yeşil olduktan sonra atılır. Önceki `faz-NN-tamam` etiketleri de gönderilir.
- **Deploy değişmezi (Faz 1 M1):** PHP-FPM; kalıcı PDO bağlantısı yok (`PDO::ATTR_PERSISTENT`); pgbouncer transaction pooling yok. `bukla:preflight` kalıcı bağlantıyı reddeder.
- **Veritabanı rolleri:** Uygulama `platform` rolüyle bağlanır (superuser değil, BYPASSRLS yok, `platform` veritabanının sahibi). Geçişler de bu rolle çalışır (`btree_gist` güvenilir eklentidir, veritabanı sahibi kurabilir). `DatabaseConnectionTest` CI'da da geçmeli.
- **Üretim koşulları (`bukla:preflight`), her biri ayrı bir satır olarak raporlanır:**
  - `app.debug` false olmalı.
  - `app.url` `https://` ile başlamalı.
  - `app.key` dolu olmalı.
  - `legal.draft` false olmalı.
  - `legal.company.*` değerlerinden hiçbiri `[` ile başlamamalı.
  - `mail.default` `log` ya da `array` olmamalı.
  - `bukla.digital_disk` `s3` olmalı ve `filesystems.disks.s3.bucket` dolu olmalı.
  - `services.webpush.public_key`, `private_key` ve `subject` dolu olmalı.
  - `session.domain` boş olmalı (Faz 7 devri: kendi alan adında 419).
  - `bukla.tls_ask_ips` içinde `127.0.0.1` ve `::1` dışında en az bir adres (proxy) olmalı; varsayılan yerel değerler yetmez.
  - `bukla.custom_domain_target` dolu olmalı (varsayılanı `sites.bukla.app`).
  - `queue.default` `database` olmalı.
  - `database.connections.pgsql.options[PDO::ATTR_PERSISTENT]` true olmamalı.
  - `payments.driver` `iyzico` ve `payments.iyzico.base_url` `https://api.iyzipay.com` olmalı (sandbox değil).
  - `whatsapp.driver` `cloud`, `bukla.otp.driver` `whatsapp`, `services.google.driver` `google` olmalı.
- **Zamanlanmış işler:** `routes/console.php`'de hazır (hatırlatma 10 dakikada bir, `bukla:prune` 04:00). Yalnızca `scheduler` konteyneri `schedule:work` çalıştırır.
- **Yedek:** Gece 03:00'te (Europe/Istanbul) tam yedek alınır. WAL sürekli arşivlenir. Saklama: `PGBACKREST_REPO1_RETENTION_FULL=14`, `PGBACKREST_REPO2_RETENTION_FULL=14`. Geri yükleme denemesi her ayın 1'inde yapılır. Stanza adı `bukla`.

## Review Focus

1. **Üretimde eksik ayarla açılış:** Birden çok ayar eksikse `bukla:preflight` ilk hatada durmamalı, hepsini listeleyip 1 ile çıkmalı. Test: Task 1 `lists every problem at once`.
2. **Son tam yedekten sonra yazılan veri:** Geri yükleme yalnızca gece yedeğini değil, sonrasında arşivlenen WAL'i de getirmeli. Test: Task 4 CI geri yükleme denemesinde yedekten sonra eklenen satır geri gelmeli.
3. **Sırların imaja ya da depoya sızması:** `.env`, `.local/` ve `storage/logs` imaja girmemeli. Push öncesinde git'te izlenen dosyalarda sır olmamalı. Test: Task 3 CI imaj adımı `test ! -e .env && test ! -e .local`; Task 6 push öncesi `git ls-files` taraması.
4. **Deploy sonrasında yüklenen görsellerin kaybolması:** `storage/app` adlandırılmış bir birimde durmalı, `app` ve `worker` aynı birimi kullanmalı. Test: Task 3 CI'da konteyner yeniden yaratılınca birime yazılan dosya yerinde olmalı.
5. **Geçişlerin iki kez ya da işçide çalışması:** Geçişleri yalnızca `app` çalıştırmalı; `worker` ve `scheduler`'da `AUTORUN_ENABLED=false` olmalı. `preflight` hata verirse geçiş hiç başlamamalı. Test: Task 3 CI'da `APP_ENV=production` ve eksik ayarlarla başlatılan konteyner açılmamalı, `migrations` tablosu oluşmamalı.

---

### Task 1: `bukla:preflight` üretim denetimi

**Files:**
- Create: `app/Console/Commands/Preflight.php`
- Test: `tests/Feature/PreflightTest.php`

**Interfaces:**
- Produces: `php artisan bukla:preflight`. Her sorun ayrı satırda yazılır, sorun varsa çıkış kodu 1, yoksa `Preflight OK` yazılır ve kod 0 olur. Ortama bakmaz, her ortamda denetler; üretimde zorlamayı Task 3'ün başlangıç betiği yapar.
- Produces: `App\Console\Commands\Preflight::problems(): list<string>` (public; test ve komut kullanır).

- [ ] **Step 1: Failing testleri yaz**

`tests/Feature/PreflightTest.php`:
- `passes with a complete production config`: `beforeEach` içinde Global Constraints'teki bütün koşulları sağlayan bir `config([...])` kurulur (ör. `app.debug=false`, `app.url=https://bukla.app`, `legal.draft=false`, şirket alanları gerçek metin, `mail.default=smtp`, `bukla.digital_disk=s3`, `filesystems.disks.s3.bucket=bukla-digital`, VAPID üçlüsü dolu, `session.domain=null`, `bukla.tls_ask_ips=['127.0.0.1', '10.0.0.2']`, `bukla.custom_domain_target=domains.bukla.app`, `queue.default=database`, `payments.driver=iyzico` + canlı iyzico adresi, `whatsapp.driver=cloud`, `bukla.otp.driver=whatsapp`, `services.google.driver=google`). `artisan('bukla:preflight')->expectsOutputToContain('Preflight OK')->assertExitCode(0)`.
- `fails on each condition`: dataset, Global Constraints listesindeki her koşul için bir bozuk değer içerir (ör. `['app.debug', true]`, `['legal.company.name', '[Şirket unvanı]']`, `['mail.default', 'log']`, `['session.domain', '.bukla.app']`, `['database.connections.pgsql.options', [PDO::ATTR_PERSISTENT => true]]`, iyzico adresi sandbox). Her biri için `Preflight::problems()` boş değildir ve komut 1 ile çıkar.
- `lists every problem at once`: `app.debug=true`, `legal.draft=true`, `mail.default=log` birlikte verilir. `problems()` sayısı 3'tür, komut çıktısı üçünü de içerir.

- [ ] **Step 2: Testi çalıştır, kırmızı olduğunu gör**

Run: `php artisan test --filter=PreflightTest`
Expected: FAIL (`bukla:preflight` komutu yok)

- [ ] **Step 3: `Preflight` komutunu yaz**

`problems()`, her koşul için `[bool $ok, string $message]` dizisini süzer. Mesajlar İngilizcedir, kod logları gibi (ör. `APP_DEBUG must be false`, `LEGAL_DRAFT must be false (lawyer approval)`). Mesajlarda değer olmaz, yalnızca değişken adı olur (sır sızmaz). Komut `$this->error()` ile listeler.

- [ ] **Step 4: Testi çalıştır, yeşil olduğunu gör**

Run: `php artisan test --filter=PreflightTest`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/Preflight.php tests/Feature/PreflightTest.php
git commit -m "feat: bukla:preflight üretim ayar denetimi"
```

---

### Task 2: S3 dosya diski ve hata takibi

**Files:**
- Modify: `composer.json`, `composer.lock` (`league/flysystem-aws-s3-v3`, `sentry/sentry-laravel`)
- Create: `config/sentry.php` (paketin yayımladığı dosya)
- Modify: `bootstrap/app.php` (`withExceptions` içinde `Integration::handles($exceptions)`)
- Modify: `.env.example` (`SENTRY_LARAVEL_DSN=`, `SENTRY_TRACES_SAMPLE_RATE=0`, `AWS_ENDPOINT=`, `DIGITAL_DISK` açıklaması, üretim notu: `LOG_CHANNEL=stderr`)
- Test: `tests/Feature/ProductionServicesTest.php`

**Interfaces:**
- Consumes: Task 1 (`Preflight`, S3 bucket koşulu)
- Produces: `config('sentry.send_default_pii') === false`; DSN boşken Sentry hiçbir şey göndermez.

- [ ] **Step 1: Failing testleri yaz**

`tests/Feature/ProductionServicesTest.php`:
- `builds the s3 disk for digital files`: `Storage::build(['driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'eu-central', 'bucket' => 'b', 'endpoint' => 'https://fsn1.your-objectstorage.com', 'use_path_style_endpoint' => true])` bir `Illuminate\Filesystem\AwsS3V3Adapter` döner (ağa çıkmaz).
- `never sends personal data to error tracking`: `expect(config('sentry.send_default_pii'))->toBeFalse()`.

- [ ] **Step 2: Testi çalıştır, kırmızı olduğunu gör**

Run: `php artisan test --filter=ProductionServicesTest`
Expected: FAIL (S3 adaptörü yok, `sentry` config yok)

- [ ] **Step 3: Paketleri kur ve bağla**

`composer require league/flysystem-aws-s3-v3 sentry/sentry-laravel`, ardından `php artisan sentry:publish --dsn=` (DSN'siz; `.env`'ye değer yazdırma) ya da `vendor:publish` ile `config/sentry.php`. `send_default_pii` `false`. `bootstrap/app.php`'ye `Sentry\Laravel\Integration::handles($exceptions);`.

- [ ] **Step 4: Testleri çalıştır**

Run: `php artisan test --filter="ProductionServicesTest|PreflightTest"`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add composer.json composer.lock config/sentry.php bootstrap/app.php .env.example tests/Feature/ProductionServicesTest.php
git commit -m "feat: S3 dijital dosya diski ve Sentry uyumlu hata takibi"
```

---

### Task 3: Uygulama imajı ve Coolify compose dosyası

**Files:**
- Create: `Dockerfile`
- Create: `.dockerignore`
- Create: `deploy/app/compose.yml`
- Create: `deploy/app/entrypoint.d/45-bukla-preflight.sh`

**Interfaces:**
- Consumes: Task 1 (`bukla:preflight`), Task 2 (paketler)
- Produces: CI'nın derleyeceği imaj (Task 5); konteyner iç portu `8080`, sağlık adresi `/up`.

- [ ] **Step 1: `Dockerfile` yaz (çok aşamalı)**

- Aşama `assets`: `node:22-alpine`. Önce `npm ci`, ardından `npm run build` çalışır ve `public/build` üretilir.
- Aşama `vendor`: `composer:2`. `composer install --no-dev --no-scripts --prefer-dist --optimize-autoloader` çalışır.
- Son aşama `serversideup/php:8.4-fpm-nginx`:
  - `USER root` ile `install-php-extensions intl bcmath gd exif` kurulur (pdo_pgsql ve zip imajda yoksa onlar da eklenir).
  - Kaynak, `vendor` ve `public/build` `--chown=www-data:www-data` ile kopyalanır.
  - `entrypoint.d` betiği `/etc/entrypoint.d/` altına kopyalanır.
  - Son satır `USER www-data`.
- Ortam: `PHP_OPCACHE_ENABLE=1`, `PHP_UPLOAD_MAX_FILE_SIZE=60M`, `PHP_POST_MAX_SIZE=60M` (`bukla.digital_max_kb` 50 MB'tır), `NGINX_CLIENT_MAX_BODY_SIZE` imaj destekliyorsa aynı değer.
- Betik numarası, imajın Laravel otomasyon betiğinden (`50-laravel-automations.sh`) önce çalışacak şekilde seçilir. Belgelerde farklıysa numara ona göre düzeltilir.

- [ ] **Step 2: `.dockerignore` yaz**

İçerik: `.env`, `.env.*` (`.env.example` hariç: `!.env.example`), `.local`, `.git`, `.superpowers`, `.playwright-mcp`, `node_modules`, `vendor`, `storage/logs/*`, `storage/framework/{cache,sessions,views}/*`, `storage/app/private/*`, `storage/app/public/*`, `tests`, `docs`, `bootstrap/cache/*.php`.

- [ ] **Step 3: `45-bukla-preflight.sh` yaz**

```sh
#!/bin/sh
# Production refuses to start with a missing or placeholder setting (Faz 9); runs before migrations.
[ "$APP_ENV" = "production" ] || exit 0
php /var/www/html/artisan bukla:preflight || exit 1
```

Dosya çalıştırılabilir olmalı (`git update-index --chmod=+x`).

- [ ] **Step 4: `deploy/app/compose.yml` yaz**

- `app`:
  - `build: {context: ../.., dockerfile: Dockerfile}`.
  - Ortam: `AUTORUN_ENABLED=true`, `AUTORUN_LARAVEL_MIGRATION=true`, `AUTORUN_LARAVEL_STORAGE_LINK=true`.
  - Birim: `storage-app:/var/www/html/storage/app`.
  - Sağlık kontrolü `/up`.
  - Coolify için ortam değişkenleri `.env.example`'daki adlarla `${VAR}` biçiminde listelenir (değer yok).
- `worker`: aynı imaj. Komut `["php", "/var/www/html/artisan", "queue:work", "--tries=3", "--max-time=3600"]`. Ortam `AUTORUN_ENABLED=false`, `stop_signal: SIGTERM`. Sağlık kontrolü imajın `healthcheck-queue` betiği. Birim `storage-app` paylaşılır.
- `scheduler`: aynı imaj. Komut `["php", "/var/www/html/artisan", "schedule:work"]`. Ortam `AUTORUN_ENABLED=false`, `stop_signal: SIGTERM`. Sağlık kontrolü `healthcheck-schedule`.
- `volumes: {storage-app: {}}`.
- Dosyanın başına tek satır yorum: alan adı yönlendirmesi ve TLS, Coolify'ın Caddy proxy'sinde yapılır (`docs/deploy/KURULUM.md`).

Bu görevin derleme ve çalıştırma denemesi Task 5'teki CI'da yapılır. Yerelde Docker yok.

- [ ] **Step 5: Commit**

```bash
git add Dockerfile .dockerignore deploy/app
git commit -m "feat: uygulama Docker imajı ve Coolify compose (app, worker, scheduler)"
```

---

### Task 4: Veritabanı imajı, yedek ve geri yükleme denemesi

**Files:**
- Create: `deploy/db/Dockerfile`
- Create: `deploy/db/compose.yml`
- Create: `deploy/db/initdb/10-app-role.sh`
- Create: `deploy/db/bin/bukla-backup`
- Create: `deploy/db/bin/bukla-restore-test`
- Create: `deploy/db/ci-backup-test.sh`

**Interfaces:**
- Produces: konteyner içinde `bukla-backup` (stanza yoksa oluşturur, ardından tam yedek alır) ve `bukla-restore-test "<sql>"` (son yedeği ve WAL'i geçici bir klasöre, 5433 portuna geri yükler, sorgunun sonucunu yazar, geçici sunucuyu durdurup siler, başarıda 0 ile çıkar). Task 5 CI ve `KURULUM.md` bunları kullanır.

- [ ] **Step 1: `deploy/db/Dockerfile` yaz**

`FROM postgres:17-bookworm`. `apt-get install -y --no-install-recommends pgbackrest` (PGDG deposu imajda var). `bin/*` `/usr/local/bin/`'e, `initdb/*` `/docker-entrypoint-initdb.d/`'ye kopyalanır. `/var/lib/pgbackrest`, `/var/log/pgbackrest` ve `/tmp/pgbackrest` klasörleri `postgres` kullanıcısına ait olur.

- [ ] **Step 2: `10-app-role.sh` yaz**

`APP_DB_PASSWORD` ortam değişkeniyle `platform` rolünü oluşturur: `LOGIN NOSUPERUSER NOBYPASSRLS`. Ardından sahibi `platform` olan `platform` veritabanını açar. Parola `psql -v` değişkeniyle verilir, komut satırına yazılmaz.

- [ ] **Step 3: `deploy/db/compose.yml` yaz**

Tek servis `db`:
- Komut: `postgres -c archive_mode=on -c "archive_command=pgbackrest --stanza=bukla archive-push %p" -c wal_level=replica -c max_wal_size=2GB`.
- Birim: `pgdata:/var/lib/postgresql/data`.
- Ortam: `POSTGRES_PASSWORD`, `APP_DB_PASSWORD`, `PGBACKREST_STANZA=bukla`, `PGBACKREST_PG1_PATH=/var/lib/postgresql/data`.
- Repo1 (Storage Box, SFTP): `PGBACKREST_REPO1_TYPE=sftp`, `PGBACKREST_REPO1_SFTP_HOST`, `PGBACKREST_REPO1_SFTP_HOST_USER`, `PGBACKREST_REPO1_SFTP_PRIVATE_KEY_FILE`, `PGBACKREST_REPO1_SFTP_HOST_KEY_HASH_TYPE`, `PGBACKREST_REPO1_PATH`, `PGBACKREST_REPO1_RETENTION_FULL=14`.
- Repo2 (Object Storage, S3): `PGBACKREST_REPO2_TYPE=s3`, `_S3_BUCKET`, `_S3_ENDPOINT`, `_S3_REGION`, `_S3_KEY`, `_S3_KEY_SECRET`, `_S3_URI_STYLE=path`, `_PATH`, `_RETENTION_FULL=14`.
- `PGBACKREST_REPO1_CIPHER_TYPE=aes-256-cbc` ve `_CIPHER_PASS`, repo2 için de aynısı.
- Portu yalnızca özel ağa açmak için tek satır yorum: Hetzner özel ağ IP'si `KURULUM.md`'de.

- [ ] **Step 4: `bukla-backup` ve `bukla-restore-test` yaz**

- `bukla-backup`: `pgbackrest stanza-create` çalışır (stanza zaten varsa hata vermez), ardından `pgbackrest --type=full backup`.
- `bukla-restore-test`:
  - Geçici klasör `mktemp -d` ile açılır.
  - `pgbackrest --pg1-path=$tmp --archive-mode=off restore` ile geri yüklenir.
  - Geçici sunucu `pg_ctl -D $tmp -o "-p 5433 -c archive_mode=off -c archive_command=/bin/true" -w start` ile açılır.
  - `pg_is_in_recovery()` false olana kadar beklenir (en çok 120 sn).
  - `psql -p 5433 -d platform -Atc "$1"` sonucu yazılır.
  - `trap` ile sunucu durdurulur ve klasör silinir.
- Her iki betik `postgres` kullanıcısıyla çalışır (`docker exec -u postgres`).

- [ ] **Step 5: `ci-backup-test.sh` yaz (CI'da Task 5 çalıştırır)**

Betik şunları sırayla yapar:
1. İmajı `bukla-db` adıyla derler.
2. Konteyneri `PGBACKREST_REPO1_TYPE=posix` ve `PGBACKREST_REPO1_PATH=/var/lib/pgbackrest` ile, repo2 olmadan başlatır.
3. Hazır olmasını bekler.
4. `create table t(id int)` ile tablo açar, `insert 1` ekler.
5. `bukla-backup` çalıştırır.
6. `insert 2` ekler, `select pg_switch_wal()` çalıştırır.
7. `pgbackrest check` çalıştırır (WAL arşivlendi mi).
8. `bukla-restore-test "select count(*) from t"` çıktısının `2` olduğunu doğrular, değilse 1 ile çıkar.
9. `select rolsuper from pg_roles where rolname='platform'` sonucunun `f` olduğunu doğrular.

Tablo `platform` veritabanında, `platform` rolüyle açılır.

- [ ] **Step 6: Commit**

```bash
git add deploy/db
git update-index --chmod=+x deploy/db/initdb/10-app-role.sh deploy/db/bin/bukla-backup deploy/db/bin/bukla-restore-test deploy/db/ci-backup-test.sh
git commit -m "feat: PostgreSQL imajı, pgBackRest yedekleri ve geri yükleme denemesi"
```

---

### Task 5: GitHub Actions

**Files:**
- Create: `.github/workflows/ci.yml`

**Interfaces:**
- Consumes: Task 3 imajı, Task 4 `ci-backup-test.sh`
- Produces: `main`'e push edilince ve PR açılınca çalışan dört iş. Deploy, depoda `COOLIFY_WEBHOOK_URL` değişkeni (repo variable) ve `COOLIFY_TOKEN` sırrı tanımlanınca çalışır.

- [ ] **Step 1: `ci.yml` yaz**

- `tests`:
  - `ubuntu-latest`, servis `postgres:17` (`POSTGRES_PASSWORD=postgres`, sağlık kontrolü `pg_isready`).
  - `shivammathur/setup-php@v2` (PHP 8.4; eklentiler `pdo_pgsql, intl, bcmath, gd, exif, zip`), `actions/setup-node@v4` (22).
  - Adımlar:
    1. `psql` ile `platform` rolü (`LOGIN NOSUPERUSER NOBYPASSRLS`, parola CI'da sabit `platform`) ve sahibi o olan `platform_test` veritabanı açılır.
    2. `composer install`, `npm ci`, `npm run build`.
    3. `cp .env.example .env`, `php artisan key:generate`. `DB_HOST=127.0.0.1`, `DB_USERNAME=platform`, `DB_PASSWORD=platform` iş ortamında verilir.
    4. `vendor/bin/pint --test`, `php artisan test`.
- `image`:
  - Adımlar:
    1. `docker build -t bukla-app .`
    2. `docker run --rm bukla-app sh -c 'test ! -e .env && test ! -e .local'`
  - Servis `postgres:17` (ağ `host`) ile önce `platform` rolü ve veritabanı açılır. Konteyner `APP_ENV=local`, `APP_KEY` (base64 rastgele), `DB_*` ile `-p 8080:8080` başlatılır. `curl --retry 30 --retry-connrefused -fsS http://localhost:8080/up` geçmeli.
  - Review Focus 4: konteyner `storage-app` birimiyle yeniden yaratılır ve önceden yazılan `storage/app/public/probe.txt` yerinde kalmalı.
  - Review Focus 5: aynı imaj `APP_ENV=production` ve eksik ayarlarla başlatılır. Konteyner 60 sn içinde sıfırdan farklı kodla çıkmalı. Ardından `psql -c "select to_regclass('migrations')"` boş dönmeli (yeni, boş bir veritabanı ile).
- `backup`: `bash deploy/db/ci-backup-test.sh`.
- `deploy`:
  - `needs: [tests, image, backup]`.
  - Koşul: `if: github.event_name == 'push' && github.ref == 'refs/heads/main' && vars.COOLIFY_WEBHOOK_URL != ''`.
  - Komut: `curl -fsS -H "Authorization: Bearer ${{ secrets.COOLIFY_TOKEN }}" "${{ vars.COOLIFY_WEBHOOK_URL }}"`.
- En üstte `concurrency: {group: ci-${{ github.ref }}, cancel-in-progress: true}`.

- [ ] **Step 2: Yerel sözdizimi denetimi**

Run: `php -r 'echo json_encode(yaml_parse_file(".github/workflows/ci.yml")) ? "ok" : "bad";'`. `yaml` eklentisi yoksa `npx --yes yaml-lint .github/workflows/ci.yml` (geçici; `package.json`'a eklenmez).
Expected: hata yok. Asıl deneme Task 6'da CI'da yapılır.

- [ ] **Step 3: Commit**

```bash
git add .github/workflows/ci.yml
git commit -m "ci: testler, imaj derleme, yedek denemesi, Coolify deploy"
```

---

### Task 6: Kurulum rehberi, GitHub'a yükleme, v1.0.0

**Files:**
- Create: `docs/deploy/KURULUM.md`
- Modify: `README.md` (Laravel şablonu yerine Bukla'nın 10 satırlık tanıtımı ve `docs/deploy/KURULUM.md` linki)
- Modify: `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md` (Faz 9 satırı: "yayın hazırlığı; sunucu kurulumu şirketten sonra")

**Interfaces:**
- Consumes: Task 1–5'in bütün adları (`bukla:preflight`, `bukla-backup`, `bukla-restore-test`, compose dosyaları, `COOLIFY_WEBHOOK_URL`, `COOLIFY_TOKEN`).

- [ ] **Step 1: `docs/deploy/KURULUM.md` yaz (Türkçe, sırayla yapılacak adımlar)**

1. **Sunucular:** Hetzner'de iki sunucu aynı özel ağda açılır: uygulama ve veritabanı. Konum Almanya ya da Finlandiya (aydınlatma metinlerinde böyle yazıyor). Ayrıca Storage Box ve Object Storage açılır. Object Storage'da iki bucket olur: dijital dosyalar (özel) ve veritabanı yedeği.
2. **Coolify:** Uygulama sunucusuna kurulur. Veritabanı sunucusu Coolify'a uzak sunucu olarak eklenir. Proxy olarak Caddy seçilir.
3. **Caddy on-demand TLS:** Global ayarda `on_demand_tls { ask http://<app-iç-adresi>:8080/internal/tls-izni }` olur. Site bloğu `https:// { tls { on_demand } reverse_proxy app:8080 }` olur. `BUKLA_TLS_ASK_IPS` proxy konteynerinin IP'sidir. Sertifika `bukla.app` ve `getbukla.com` için normal, `*.bukla.app` ve esnaf alan adları için ihtiyaç anında alınır.
4. **DNS:** `bukla.app` A kaydı, `*.bukla.app` A kaydı, `getbukla.com` A kaydı. `BUKLA_CUSTOM_DOMAIN_TARGET` için CNAME hedefi. Cloudflare kullanılmaz.
5. **Veritabanı:** `deploy/db/compose.yml` Coolify'da açılır. Sonra `docker exec -u postgres <db> bukla-backup` bir kez çalıştırılır. Coolify zamanlanmış görevleri:
   - `bukla-backup`: her gün 03:00.
   - `bukla-restore-test "select count(*) from tenants"`: her ayın 1'i.
   Bir de "yedek gelmedi" uyarısı kurulur: Coolify görev hatası bildirimi.
6. **Uygulama:** `deploy/app/compose.yml` Coolify'da açılır ve üretim ortam değişkenleri girilir. Liste `.env.example`'daki her ad ve üretim değerleridir:
   - `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr`
   - `DIGITAL_DISK=s3`
   - `PAYMENT_DRIVER=iyzico`, `IYZICO_BASE_URL=https://api.iyzipay.com`
   - `WHATSAPP_DRIVER=cloud`, `OTP_DRIVER=whatsapp`, `GOOGLE_DRIVER=google`
   - `SESSION_DOMAIN` boş
   - `LEGAL_DRAFT=false` ve `LEGAL_COMPANY_*`
   - Google Workspace SMTP: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, uygulama parolası
   - `SENTRY_LARAVEL_DSN`
   Değerler `~/.secrets/anahtarlar.env`'den gelir, rehbere yazılmaz.
7. **Bir kez çalışacak komutlar:**
   - `php artisan bukla:vapid` (`--force` olmadan), `VAPID_SUBJECT=mailto:...`
   - `php artisan bukla:superadmin <e-posta>`
   - `php artisan bukla:billing-sync`
   - `php artisan bukla:whatsapp-platform-templates` 
8. **Dış bağlantılar:**
   - Meta webhook adresi `https://bukla.app/webhooks/whatsapp` ve doğrulama sırrı.
   - iyzico webhook adresi `/webhooks/iyzico` ve `IYZICO_WEBHOOK_SIGNATURE_REQUIRED=true`.
   - Google OAuth yönlendirme adresi `/panel/google/donus`.
9. **GitHub deploy:** Coolify'da uygulamanın deploy webhook adresi ve API anahtarı alınır. Depoda `COOLIFY_WEBHOOK_URL` değişken, `COOLIFY_TOKEN` sır olarak eklenir. Bundan sonra `main`'e push yapılınca önce testler, sonra deploy çalışır.
10. **Hata takibi:** GlitchTip, Coolify'da tek tıkla kurulan servis olarak açılır, DSN'i `SENTRY_LARAVEL_DSN`'e girilir. Sentry.io kullanılırsa yurt dışı aktarım olur; aydınlatma metnine eklenir ve avukata sorulur.
11. **Açılış kontrol listesi:**
    - `bukla:preflight` `Preflight OK` verir (konteyner açıldıysa vermiştir).
    - `/up` 200 döner.
    - Smoke komutları çalıştırılır: `bukla:iyzico-smoke`, `bukla:whatsapp-smoke`, `bukla:google-smoke {slug}`.
    - Gerçek telefonda push denenir: Android Chrome ve ana ekrana eklenmiş iPhone (Faz 6 devri).
    - Gerçek bir alan adıyla TXT doğrulaması ve sertifika denenir (Faz 7 devri).
    - Bir geri yükleme denemesi elle yapılır.
    - Yasal metin sürümleri avukat onayından sonra artırılır.
12. **Esnaf hesabını kapatma (destek talebiyle, elle; Faz 8 devri):**
    1. Açık randevu ve siparişler kontrol edilir; açık randevusu olan müşterilere bildirilir.
    2. Superadmin'de esnaf `status` askıya alınır ve abonelik iptal edilir.
    3. WhatsApp bağlantısı kaldırılır.
    4. Muhasebe kayıtları 10 yıl tutulur; müşteri verileri için KVKK talepleri bu süre boyunca karşılanır.
    5. İşlem geçmişine not düşülür.
    Komut yok. Kullanılan ekranların adları superadmin panelinden okunur.

- [ ] **Step 2: Bütün testler ve biçim denetimi**

Run: `export OPENSSL_CONF="$(dirname "$(php -r 'echo PHP_BINARY;')")/extras/ssl/openssl.cnf" && php artisan test && vendor/bin/pint --test`
Expected: tüm testler PASS, pint temiz

- [ ] **Step 3: Commit**

```bash
git add docs/deploy/KURULUM.md README.md docs/superpowers/plans/2026-11-22-00-yol-haritasi.md
git commit -m "docs: kurulum ve açılış rehberi"
```

- [ ] **Step 4: Push öncesi sır taraması**

Run: `git ls-files | grep -E '(^|/)\.env$|\.local/|\.pem$|id_ed25519|pg-.*\.txt'` → boş olmalı.
Run: `git grep -nE '(sk_live|BEGIN (RSA|EC|OPENSSH) PRIVATE KEY|JBSWY3DPEHPK3PXP)' -- . ':!docs/superpowers/PROGRESS.md'` → boş olmalı. Deneme 2FA anahtarı yalnızca PROGRESS.md'deki yerel notta bulunur; o not "yalnızca yerel deneme verisi" diye işaretlidir.
Run: `git log --all --diff-filter=A --name-only --format= | sort -u | grep -E '(^|/)\.env$|\.local/'` → boş olmalı (geçmişte de sır yok).

- [ ] **Step 5: Kullanıcıdan push onayı al**

Kullanıcıya şu söylenir: "`ornek-hesap/Bukla` (özel) deposuna `main` dalı ve `faz-01..08` etiketleri gönderilecek." Kullanıcı açıkça onay vermeden sonraki adıma geçilmez.

- [ ] **Step 6: Push ve CI**

```bash
git remote add origin https://github.com/ornek-hesap/Bukla.git
git push -u origin main
git push origin --tags
gh run watch --exit-status
```

Expected: `tests`, `image` ve `backup` yeşil. `deploy` atlanır (`COOLIFY_WEBHOOK_URL` yok). Kırmızı iş olursa `superpowers:systematic-debugging` ile düzeltilir, ayrı commit atılır, push edilir ve yeniden izlenir.

- [ ] **Step 7: `v1.0.0` etiketi**

```bash
git tag -a v1.0.0 -m "Bukla MVP v1.0.0 (yayına hazır; sunucu kurulumu docs/deploy/KURULUM.md)"
git push origin v1.0.0
```

---

### Task 7: Faz kapısı

- [ ] `php artisan test` → tüm testler geçer (kullanıcıya özet)
- [ ] `vendor/bin/pint --test` → temiz
- [ ] Bu plandaki tüm kutular `[x]`
- [ ] `git tag faz-09-tamam` ve `git push origin faz-09-tamam`
- [ ] `PROGRESS.md`:
  - Faz 9 "tamamlandı (sunucu kurulumu şirketten sonra, `KURULUM.md`)".
  - Kullanıcı işlerine "Sunucular + Coolify + DNS + Google Workspace SMTP" maddesi eklenir.
  - Çalışma kuralı güncellenir: artık her commit `main`'e push edilir.
  - Faz 10 "onay bekliyor".
- [ ] `CLAUDE.md` "GitHub yok" kuralı güncellenir: "MVP yüklendi; `main`'e push → CI → (webhook tanımlıysa) Coolify deploy."
- [ ] Kullanıcıya faz özeti verilir, sonra **DUR**.
