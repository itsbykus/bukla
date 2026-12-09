# Bukla

Hizmet satan herkes için tek link. Kuaför, berber, diyetisyen, psikolog, koç ya da freelancer kendi sayfasını açar; randevu verir, kapora ya da tam ödeme alır, paket, üyelik ve dijital ürün satar. Müşteri hesap açmadan randevu alır ve öder.

Bukla çok kiracılı (multi-tenant) bir Laravel uygulamasıdır. Kendi sunucunda çalıştırabilir, değiştirebilir ve kendi ürününe temel yapabilirsin. Lisans: [MIT](LICENSE).

> **Durum:** Kod tamam, testler geçiyor, ama henüz canlıda çalışmadı. Ödeme, WhatsApp, Google Takvim ve Paraşüt bağlantıları testlerde sahte istemcilerle ve sağlayıcıların deneme ortamlarında yazıldı. Gerçek hesaplarla doğrulanmadı. Yasal metinler (`resources/views/legal/`) taslaktır ve avukat onayından geçmedi. Kendi işinde kullanmadan önce bunları kendin kontrol et.

## Neler var

**Esnaf sayfası ve randevu**
- `{alan-adı}/{esnaf}` adresinde herkese açık sayfa ve mağaza. Esnaf kendi alan adını da bağlayabilir; sertifika Caddy ile anında alınır.
- Hizmet, personel, çalışma saatleri ve tatiller. Uygun saatler bunlardan hesaplanır, aynı saat iki kez satılmaz.
- Telefon doğrulamalı randevu, iptal ve erteleme kuralları, "Randevularım" sayfası.
- Paketler (ör. 10 seans), aylık yenilenen üyelikler, satın alınınca indirilen dijital dosyalar.

**Ödeme**
- iyzico pazaryeri: esnafın payı kendi IBAN'ına aktarılır. Kapora ya da tam ödeme.
- PayTR ve esnafın kendi iyzico anahtarlarıyla ödeme alma seçeneği.
- Paraşüt üzerinden e-arşiv fatura.

**İletişim**
- WhatsApp Cloud API ile onay, hatırlatma ve doğrulama mesajları (esnafın kendi numarasından).
- İsteğe bağlı yapay zekâ asistanı: WhatsApp'tan yazan müşteriye uygun saatleri söyler ve randevu alır (Claude API).
- Esnaf paneline Web Push bildirimleri.
- Google Takvim: randevular takvime yazılır, takvimdeki dolu saatler randevuya kapanır.

**Paneller**
- Esnaf paneli (`/panel`): randevular, müşteriler, notlar, kazançlar, muhasebe özeti ve Excel dışa aktarma, sayfa düzenleyici, tema rengi.
- Yönetici paneli (`/admin`): kiracılar, planlar, siparişler, iadeler, ödeme bilgileri, KVKK talepleri, destek talepleri, denetim kayıtları.
- İki adımlı giriş, ödeme bilgileri ekranı yalnızca iki adımlı girişten sonra açılır.

**KVKK ve güvenlik**
- Kiracı verisi iki katmanla ayrılır: Eloquent global scope ve PostgreSQL satır düzeyi güvenlik (RLS). Uygulama superuser olmayan bir rolle bağlanır.
- TCKN, IBAN, notlar ve erişim jetonları şifreli saklanır.
- Silme talebinde kişisel veri anonimleştirilir, muhasebe kayıtları kalır. Saklama süresi dolan veri her gece temizlenir.
- Türkçe ve İngilizce arayüz.

## Teknoloji

- PHP 8.4, Laravel 13, Filament 5, Livewire, Alpine, Tailwind (Vite)
- PostgreSQL 17 (RLS), Laravel kuyruğu ve zamanlayıcısı
- Pest ile testler, Pint ile kod biçimi
- Docker imajları ve Coolify için compose dosyaları (`deploy/`), pgBackRest ile yedek

## Yerelde çalıştırma

Gerekenler: PHP 8.4 (`pdo_pgsql`, `intl`, `bcmath`, `gd`, `exif`, `zip`), Composer, Node 22, PostgreSQL 17.

1. Veritabanı rolünü ve veritabanlarını aç. Rol superuser olmamalı, yoksa RLS denetlenmez:

   ```sql
   CREATE ROLE platform LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD 'bir-parola';
   CREATE DATABASE platform OWNER platform;
   CREATE DATABASE platform_test OWNER platform;
   ```

2. Kur ve ayarla:

   ```bash
   composer install
   npm ci && npm run build
   cp .env.example .env
   php artisan key:generate
   ```

   `.env` içinde `DB_PASSWORD` değerini gir. Diğer değişkenlerin ne işe yaradığı `.env.example` dosyasında yazıyor. Ödeme, WhatsApp ve Google anahtarları olmadan da uygulama açılır; o bölümler kapalı kalır.

3. Tabloları ve planları oluştur, yönetici hesabını aç:

   ```bash
   php artisan migrate --seed
   php artisan bukla:superadmin sen@ornek.com --name="Adın"
   php artisan serve
   ```

   Web Push kullanacaksan `php artisan bukla:vapid` ile anahtar üret. Windows'ta bu komut ve testlerden önce PHP'nin `openssl.cnf` dosyası `OPENSSL_CONF` ile gösterilmeli.

## Testler

```bash
php artisan test
vendor/bin/pint --test
```

Testler `platform_test` veritabanında, `platform` rolüyle çalışır (`phpunit.xml`). Dış servislerin hepsi sahte istemcilerle test edilir; anahtar gerekmez.

## Canlıya alma

Adım adım rehber: [`docs/deploy/KURULUM.md`](docs/deploy/KURULUM.md). Özet: iki sunucu (uygulama ve veritabanı), Coolify ve Caddy, S3 uyumlu depolama, gece yedeği ve aylık geri yükleme denemesi. Açılıştan önce `php artisan bukla:preflight` üretim ayarlarını denetler.

GitHub Actions her push'ta testleri, imaj derlemesini ve yedekten geri yükleme denemesini çalıştırır. Depoda `COOLIFY_WEBHOOK_URL` değişkeni tanımlıysa testler geçince deploy eder.

## Belgeler

- Ürün tasarımı: [`docs/superpowers/specs/`](docs/superpowers/specs/)
- Yol haritası ve faz planları: [`docs/superpowers/plans/`](docs/superpowers/plans/)
- Durum: [`docs/superpowers/PROGRESS.md`](docs/superpowers/PROGRESS.md)
- Marka kitabı, renk ve tipografi token'ları: [`docs/brand/`](docs/brand/)
- KVKK ve güvenlik kontrol listesi: [`docs/superpowers/kvkk-guvenlik-kontrol-listesi.md`](docs/superpowers/kvkk-guvenlik-kontrol-listesi.md)

Belgeler ve kod yorumlarının bir kısmı Türkçedir.

## Lisans

[MIT](LICENSE). "Bukla" adı ve logosu bu lisansın konusu değildir; kendi ürününü yayınlıyorsan başka bir ad ve logo kullan.
