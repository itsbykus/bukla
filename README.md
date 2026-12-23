<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/banner-dark.svg">
    <img src=".github/readme/banner-light.svg" alt="Bukla: Linkini paylaş, gerisi Bukla'da." width="100%">
  </picture>
</p>

<p align="center">
  <a href="https://getbukla.com"><img src="https://img.shields.io/badge/getbukla.com-yak%C4%B1nda-0e5a4b" alt="getbukla.com: yakında"></a>
  <a href="https://www.instagram.com/getbukla/"><img src="https://img.shields.io/badge/Instagram-%40getbukla-0e5a4b?logo=instagram&logoColor=white" alt="Instagram: @getbukla"></a>
  <a href="https://github.com/itsbykus/bukla/actions/workflows/ci.yml"><img src="https://github.com/itsbykus/bukla/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/lisans-MIT-0e5a4b" alt="Lisans: MIT"></a>
  <img src="https://img.shields.io/badge/PHP-8.4-0e5a4b" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/Laravel-13-0e5a4b" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Filament-5-0e5a4b" alt="Filament 5">
  <img src="https://img.shields.io/badge/PostgreSQL-17%20%2B%20RLS-0e5a4b" alt="PostgreSQL 17 ve RLS">
</p>

<p align="center">
  <a href="#neler-var">Neler var</a> ·
  <a href="#nasıl-çalışır">Nasıl çalışır</a> ·
  <a href="#yerelde-çalıştırma">Yerelde çalıştırma</a> ·
  <a href="#canlıya-alma">Canlıya alma</a> ·
  <a href="#belgeler">Belgeler</a>
</p>

# Bukla

**Hizmet satan herkes için tek link.** Tanıtım ve bekleme listesi: [getbukla.com](https://getbukla.com). Kuaför, berber, diyetisyen, psikolog, koç ya da freelancer kendi sayfasını açar; randevu verir, kapora ya da tam ödeme alır, paket, üyelik ve dijital ürün satar. Müşteri hesap açmadan randevu alır ve öder.

Bukla çok kiracılı (multi-tenant) bir Laravel uygulamasıdır. Kendi sunucunda çalıştırabilir, değiştirebilir ve kendi ürününe temel yapabilirsin. Lisans: [MIT](LICENSE).

> [!IMPORTANT]
> **Durum:** Kod tamam, testler geçiyor, ama henüz canlıda çalışmadı. Ödeme, WhatsApp, Google Takvim ve Paraşüt bağlantıları testlerde sahte istemcilerle ve sağlayıcıların deneme ortamlarında yazıldı. Gerçek hesaplarla doğrulanmadı. Yasal metinler (`resources/views/legal/`) taslaktır ve avukat onayından geçmedi. Kendi işinde kullanmadan önce bunları kendin kontrol et.

## Bir bakışta

| | |
|---|---|
| **Esnaf için** | Tek link, kendi alan adı, panelden randevu, kazanç ve muhasebe özeti |
| **Müşteri için** | Hesap yok: saat seç, telefonu doğrula, öde, WhatsApp'tan onay al |
| **Ödeme** | iyzico pazaryeri, PayTR ya da esnafın kendi iyzico hesabı; Paraşüt ile e-arşiv |
| **Veri** | Kiracı ayrımı hem uygulamada hem PostgreSQL RLS ile; hassas alanlar şifreli |
| **Dil** | Türkçe ve İngilizce arayüz |

## Nasıl çalışır

```mermaid
flowchart LR
    M([Müşteri]) -->|linke tıklar| S[Esnaf sayfası]
    S --> Saat[Uygun saati seçer]
    Saat --> OTP[Telefonu doğrular]
    OTP --> Odeme{Ödeme var mı?}
    Odeme -->|evet| Pay[iyzico / PayTR]
    Odeme -->|hayır| R[Randevu kesinleşir]
    Pay --> R
    R --> WA[WhatsApp onayı ve hatırlatma]
    R --> Panel[Esnaf paneli ve Web Push]
    R --> Takvim[Google Takvim]
    Pay --> Fatura[Paraşüt e-arşiv]
```

## Neler var

**Esnaf sayfası ve randevu**
- `{esnaf}.{alan-adı}` adresinde herkese açık sayfa ve mağaza (eski `{alan-adı}/{esnaf}` biçimi oraya yönlenir). Esnaf kendi alan adını da bağlayabilir; sertifika Caddy ile anında alınır.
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
