# Bukla

Randevu ve mağaza platformu: esnaf kendi sayfasından randevu, paket, üyelik ve dijital ürün satar; müşteri hesap açmadan alışveriş yapar.

- Laravel 13, PostgreSQL 17 (çok kiracılı, RLS), Filament 5, Livewire, Pest
- Ödeme: iyzico pazaryeri · Bildirim: WhatsApp Cloud API, Web Push · Takvim: Google

## Belgeler

- Tasarım: `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md`
- Durum ve yol haritası: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`
- Marka: `docs/brand/`
- Kurulum ve açılış: [`docs/deploy/KURULUM.md`](docs/deploy/KURULUM.md)

## Geliştirme

`composer install && npm ci && npm run build`, ardından `php artisan test`. Testler `platform_test` veritabanında, superuser olmayan `platform` rolüyle çalışır (`phpunit.xml`).

`main`'e push: GitHub Actions testleri, imajı ve yedek denemesini çalıştırır; geçerse (webhook tanımlıysa) Coolify deploy eder.
