# Randevu + Mağaza Platformu: Yol Haritası (MVP v1.0.0'a kadar)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

- **Goal:** Tasarım dokümanındaki platformu fazlar halinde, her fazın sonunda kullanıcı onayı alarak MVP (v1.0.0) seviyesine getirmek.
- **Architecture:** Tek parça Laravel uygulaması ve PostgreSQL. Çok kiracılı yapı iki katmanla korunur: Eloquent global scope ve PostgreSQL RLS. Superadmin ve esnaf panelleri Filament ile, herkese açık sayfalar Blade + Livewire ile yapılır. Arka plan işleri Laravel kuyruğu ve zamanlayıcısıyla yürür. Üretim ortamı Hetzner ve Coolify.
- **Tech Stack:** PHP 8.4, Laravel (güncel kararlı), PostgreSQL 17, Filament (güncel kararlı, v4+), Livewire/Alpine, Pest, iyzico, Meta WhatsApp Cloud API, S3 uyumlu depolama (Hetzner Object Storage).
- **Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md`

## Çalışma kuralları (kullanıcı kararı, her faz için geçerli)

1. **Faz kapısı:** Her fazın sonunda çalışma **durur**. Faz özeti verilir ve kullanıcıdan onay istenir. Kullanıcı **"devam"** demeden sonraki faza geçilmez.
2. **Faz planı faz başında yazılır:** Bu dosya fazların hedefini ve kapsamını tanımlar. Ayrıntılı görev planı (`2026-11-22-faz-NN-*.md`), o faz başladığında, önceki fazın gerçek kodu üzerinden writing-plans ile yazılır. İstisna: Faz 1'in planı hazır.
3. **Kaldığı yerden devam:** Durum `docs/superpowers/PROGRESS.md` dosyasında tutulur. Elektrik kesintisi, kredi bitmesi ya da kullanım limiti gibi durumlarda kayıp olmaması için:
   - Biten her adımın plan dosyasındaki kutusu `[x]` yapılır.
   - Biten her görevden sonra yerel commit atılır ve `PROGRESS.md` güncellenir.
   - Kullanıcı **"kaldığın yerden devam et"** dediğinde şu sıra izlenir:
     1. `PROGRESS.md` okunur.
     2. Aktif plan dosyası okunur.
     3. `git status` ve `git log -3` çalıştırılır.
     4. Commit edilmemiş değişiklik varsa incelenir ve testleri çalıştırılır. Yarım kalan adım ya tamamlanır ya da geri alınıp yeniden yapılır.
     5. İlk işaretlenmemiş adımdan devam edilir.
4. **Git yalnızca yerelde:** MVP hazır olana kadar hiçbir şey GitHub'a ya da başka bir uzak depoya gönderilmez. Remote eklenmez, push yapılmaz. Her fazın sonunda yerel etiket atılır: `faz-NN-tamam`.
5. **Yayın:** MVP bitince (Faz 9) GitHub'da depo açılır ve `v1.0.0` etiketiyle push edilir. Bundan sonra `main` dalına gelen her değişiklik üretim ortamına otomatik yansır.
6. **n8n, Supabase ve Cloudflare kullanılmaz.**
7. **Gizli bilgiler:** Anahtarlar `~/.secrets/anahtarlar.env` dosyasından **sadece gerekenler**, komutla projenin `.env` dosyasına kopyalanır. Değerler okunmaz ve ekrana yazdırılmaz. `.env` git'e girmez. Değişken adları değersiz olarak `.env.example`'a yazılır.

## Kullanıcının paralel yürüteceği işler (kod dışı)

Bunlar uzun sürebildiği için Faz 1 ile birlikte başlatılmalı. Durumları `PROGRESS.md`'de izlenir.

- [ ] Meta Business doğrulaması ve **Tech Provider** başvurusu (WhatsApp Embedded Signup v4 + coexistence için)
- [ ] iyzico pazaryeri başvurusu. iyzico'ya sorulacaklar:
  - Bireysel alt üye onay koşulları
  - Pazaryeri modelinde tekrarlı çekim (üyelik teklifleri)
  - Gerçek komisyon oranları
- [ ] Marka adı ve alan adı. O zamana kadar kodda yapılandırmadan okunan "platform" adı kullanılır.
- [ ] Avukat: mesafeli satış, aydınlatma metni, kullanım şartları ve veri işleme sözleşmesi şablonları (Faz 8'den önce)

## Fazlar

| Faz | Ad | Kapsam (spec bölümü) | Faz sonunda çalışan şey |
|---|---|---|---|
| 1 | Temel | Ortam, Laravel iskeleti, para tipi, çok kiracılı yapı + RLS, kullanıcı/rol/giriş, iki Filament paneli, çok dil + meslek terimleri, paketler + özellik açma, superadmin iskeleti (§5, §11, §12-superadmin iskeleti, §13) | Esnaf kayıt olur ve kendi paneline girer, başkasınınkine giremez. Superadmin esnafları ve paketleri yönetir. Fiyatlar panelden değişir |
| 2 | Esnaf sayfası + randevu motoru | Personel, çalışma saatleri, hizmetler; müsaitlik hesabı; Bio/Mağaza sayfası (üstte sabit düğme, varsayılan Bio), `/{slug}` ve `/{slug}/magaza`, alt alan adı; randevu penceresi; ödemesiz randevu (§6, §8) | Müşteri esnaf sayfasından ödemesiz randevu alabilir. Çakışmalar engellenir |
| 3 | Ödeme | Sağlayıcıdan bağımsız ödeme arayüzü + iyzico pazaryeri: alt üye kaydı, tahsilat (tam ödeme/kapora), kesinti (iyzico dahil, paket oranı), iade, aktarım; 10 dk saat rezervi; mesafeli satış onayı; platform abonelik tahsilatı + yıllık plan (§7, §10, §11) | iyzico test ortamında kapora/tam ödemeli randevu ve paket ücreti tahsil edilir, kesinti doğru hesaplanır |
| 4 | Müşteri akışı | OTP (gönderici arayüzü; WhatsApp sürücüsü Faz 5'te, şimdilik log/e-posta sürücüsü), "Randevularım" (imzalı link), iptal/erteleme kuralları, seans paketleri ve bakiye, dijital dosya satışı + süreli link (§7) | Müşteri hesapsız alışveriş yapar, randevusunu yönetir, paketini kullanır, dosyasını indirir |
| 5 | WhatsApp | Tech Provider entegrasyonu, Embedded Signup v4 + coexistence, şablonlar (dil bazlı), onay/hatırlatma/iptal/teslim/OTP; bağlı olmayan esnaf için kurallar (Başlangıç: e-posta; Standart/Pro: platform numarası + aylık sınır); kopan bağlantı uyarısı (§9) | Esnaf numarasını bağlar, bildirimler WhatsApp'tan gider |
| 6 | Esnaf paneli tamamı | Bugün ekranı, takvim, müşteriler (şifreli notlar), kazançlar, ön muhasebe + Excel/PDF dışa aktarma, sayfam/görünüm ayarları, 5 dakikalık ilk kurulum sihirbazı, PWA + bildirimler, gelmedi işareti ve oranı (§12) | Spec'teki esnaf paneli eksiksiz çalışır |
| 7 | Standart/Pro özellikleri | Kendi alan adı + otomatik SSL (doğrulanmış alan adına), kendi iyzico hesabı (%0 kesinti), üyelik teklifleri (tekrarlı tahsilat), Google Takvim/Meet bağlantısı, "platform ile oluşturuldu" yazısını kaldırma, paket düşürme kuralları (§6, §8, §10, §11) | Paket farkları çalışır |
| 8 | KVKK, yasal ve güvenlik | Aydınlatma/açık rıza metinleri, çerez tercihleri, ilgili kişi talepleri (silme/erişim), yasal metin şablonları (ülke/dil), superadmin panelleri (iadeler, aktarımlar, WhatsApp, destek, loglar, esnafın gözünden görüntüleme + kayıt), 2FA zorunlulukları, istek sınırlaması (§12, §13, §14) | Uyum ve güvenlik kontrol listesi kapanır |
| 9 | MVP yayını (yayın hazırlığı) | Hetzner'de 2 sunucu + Coolify, PostgreSQL yedekleri (gece + WAL) ve geri yükleme testi, S3 depolama, SMTP, hata takibi; GitHub deposu, `v1.0.0` etiketi, GitHub Actions'ta testler → başarılıysa Coolify deploy webhook'u (main'e push = otomatik güncelleme) (§13) | Sistem kuruluma hazır: imajlar, yedek, CI, rehber (`docs/deploy/KURULUM.md`). Sunucular ve canlı açılış şirket kurulumundan sonra (kullanıcı kararı 2026-11-25) |
| 10 | MVP sonrası (tamamlandı, faz-10-tamam) | Yapay zekâ ile WhatsApp randevusu (Pro) ✓, esnaf adına e-arşiv fatura ✓ (faz-10-e-arsiv-tamam), EN dili ✓ (faz-10-en-tamam), PayTR ✓ (faz-10-paytr-tamam) (§15/9) | Ayrı ayrı onaylanır |
| 11 | Ertelenen küçük işler (tamamlandı, faz-11-tamam) | PROGRESS ve "devredilenler"de birikmiş, dış hesap gerektirmeyen düzeltmeler (`2026-11-26-faz-11-ertelenenler.md`) | Erteleme, WhatsApp asistanı, Paraşüt hataları, KVKK linki, superadmin tarihleri, saklama budaması |
| 12 | Canlıya çıkış (planlandı, şirket kurulunca) | KURULUM.md'nin uygulanması, staging'de dış servis doğrulamaları (iyzico, Meta, Google, Paraşüt, PayTR, Anthropic), yasal metinler, açılış (`2026-11-26-faz-12-canliya-cikis.md`) | `APP_ENV=production`, ilk canlı sürüm `v1.1.0` |

**[Öneri/Claude] Faz 9 dağıtım düzeni:** GitHub Actions testleri çalıştırır, sadece testler geçerse Coolify'ın deploy webhook'unu tetikler. Coolify veritabanı geçişlerini (`php artisan migrate --force`) dağıtım sırasında çalıştırır. Böylece kırık kod otomatik yayına çıkmaz.

## Faz kapısı kontrol listesi (her fazın son görevi)

- [ ] `php artisan test` → tüm testler geçiyor (çıktı kullanıcıya özetlenir)
- [ ] `vendor/bin/pint --test` → kod biçimi temiz
- [ ] Faz planındaki tüm kutular `[x]`
- [ ] `git tag faz-NN-tamam` (yerel)
- [ ] `PROGRESS.md`: faz "tamamlandı", sıradaki faz "onay bekliyor"
- [ ] Kullanıcıya faz özeti: yapılanlar, açık kalanlar, sıradaki fazın kapsamı. Sonra **DUR**, "devam" bekle.

## Faz 1 incelemesinden sonraki fazlara devredilenler

- **Faz 2:** RLS kapsam testi ekle. `tenant_id` sütunu olan her tablo RLS + FORCE açık olmalı (M8). Eşzamanlı aynı slug kaydında 500 yerine form hatası ver (M11). E-postaları küçük harfe çevir ve `lower(email)` üzerinde unique index oluştur (M5). `tenants.plan_code` → `plans.code` FK (M9). RLS koşulunda `current_setting` değerini sütun tipine cast et (M7).
- **Faz 6:** `Tenant::$fillable`'dan `status` ve `plan_code`'u çıkar, bunları yalnızca admin metotlarıyla değiştir (M3). Panellerden birinden çıkış yapınca diğerinden de çıkılıyor, bunu incele (M13).
- **Faz 8:** `audit_logs`'u veritabanı seviyesinde salt-ekleme yap (M12). Transaction rollback sonrası tenant GUC ile PHP durumunu eşitle (M2).
- **Faz 9 (dağıtım değişmezi):** PHP-FPM, kalıcı (persistent) PDO bağlantısı yok, pgbouncer transaction pooling yok. Bunlardan biri değişirse istek sonunda tenant ve bypass ayarlarını sıfırlayan bir adım ekle (M1).

## Faz 4'ten sonraki fazlara devredilenler

- **Faz 5:** OTP için `OtpSender` WhatsApp sürücüsü (Meta authentication şablonu, platform numarası). Üretimde `log`/`array` sürücüleri reddedilir. Randevu onayı ve dijital teslim mesajı WhatsApp'tan gider, içinde "Randevularım" linki (`Customer::myBookingsUrl`) bulunur.
- **Faz 6:** Esnafın elle paket tanımlaması ve paket iadesi, müşteri detayında paket bakiyesi. Teklif formunda tür bazlı etiketler ("Hizmet adı" yerine "Ad").
- **Faz 8:** Randevularım üzerinden KVKK silme/erişim talebi. Dijital içerikte cayma hakkı metni avukata.
- **Kuyruk kuralı (Faz 4'te öğrenildi):** Kiracı verisi taşıyan kuyruk işleri model değil id saklar ve işi `CurrentTenant::run()` içinde yapar. `SerializesModels`, kiracı bağlamı olmadan modeli bulamaz.

## Faz 5'ten sonraki fazlara devredilenler

- **Faz 6:** Paket bakiyesi mesajı ve esnafın elle gönderdiği ödeme linki (§9 listesinde var). Panelde müşteri mesajları geçmişi (`customer_messages`). Panel özel görünümlerinde Tailwind sınıfı yok: Filament bileşenleri ya da satır içi marka değişkenleri kullanılır (Faz 5 tarayıcı denemesinde görüldü).
- **Faz 8:** Superadmin WhatsApp bağlantıları ekranı (şablon onay durumları ayrıntısıyla). Müşteriye giden mesajlar için KVKK aydınlatması.
- **Faz 9:** `WHATSAPP_DRIVER=cloud`, `OTP_DRIVER=whatsapp`; Meta webhook adresi ve imza sırrı; kuyruk işçisi ve zamanlayıcı (hatırlatmalar 10 dakikada bir).
- **Faz 10:** EN şablon metinleri (`lang/en/whatsapp.php`) ve dil bazlı şablon oluşturma.

## Faz 6'dan sonraki fazlara devredilenler

- **Faz 7:** Esnafın elle gönderdiği ödeme linki (ödeme linki sayfasıyla, üyelik tahsilatıyla birlikte). Paket bakiyesi mesajı (WhatsApp, §9). Zil, kişinin tüm işletmelerinin bildirimlerini birlikte gösteriyor; birden çok işletmesi olan owner için işletmeye göre süz.
- **Faz 9:** Sunucuda `php artisan bukla:vapid` bir kez çalıştırılır (`--force` olmadan), `VAPID_SUBJECT` sitenin https adresi ya da bir `mailto:` olur. Push bildiriminin ekranda göründüğü gerçek bir telefonda (Android Chrome ve "Ana Ekrana Ekle" ile kurulmuş iPhone) denenir. CI'da testlerden önce `npm run build` çalışır.

## Faz 7'den sonraki fazlara devredilenler

- **Faz 8:** Mesafeli satış ve ön bilgilendirme metni paket ve üyelikte de randevu dilinde; üyeliğin aylık yenilenmesine dair madde yok (avukat). Üyelik siparişleri Kazançlar'dan iade edilemiyor (yalnızca kullanılmamış paket ve dosya); önceden ödenmiş, henüz başlamamış ay için kural belirlenecek.
- **Faz 9:** `SESSION_DOMAIN` boş kalmalı (host'a özel çerez), yoksa kendi alan adındaki sayfada Livewire 419 verir. Caddy on-demand TLS `ask` adresi `/internal/tls-izni`, `BUKLA_TLS_ASK_IPS` proxy'nin adresi, `BUKLA_CUSTOM_DOMAIN_TARGET` CNAME hedefi. `GOOGLE_DRIVER=google` + OAuth istemcisi; ilk denemede `php artisan bukla:google-smoke {slug}`. Gerçek bir alan adıyla TXT doğrulaması ve sertifika denemesi.
- **Sonra (küçük):** Randevu başka personele taşınınca Google etkinliği eski personelin takviminde kalıyor. Paneldeki "Görüşme" sütunu bağlantı gibi görünmüyor.
- **iyzico'ya sorulacak:** Pazaryerinde kayıtlı kartla (cardUserKey/cardToken) alt üye kırılımlı tekrarlı çekim. Olursa üyelik yenilemesi linkten otomatik çekime geçer.

## Faz 8'den sonraki fazlara devredilenler

- **Faz 9:** `.env`'de `LEGAL_COMPANY_NAME`, `LEGAL_COMPANY_ADDRESS`, `LEGAL_COMPANY_EMAIL` doldurulur; avukat onayından sonra `LEGAL_DRAFT=false` ve değişen metinlerin sürümü artırılır. Yayında taslak ya da yer tutucu kalırsa açılışta hata veren bir kontrol eklenir (taslakken alınan siparişin sözleşme kopyasında "TASLAK" kalıcı olur). `bukla:prune` zamanlayıcıyla her gün çalışır. Esnaf hesabını kapatma adımları (destek talebiyle, elle) yazılır. Yedekleme ve geri yükleme denemesi.
- **Sonra (küçük, Faz 8 son inceleme):** Toplu sorgu güncellemeleri gözünden görüntülemede kaydedilmiyor (ör. kendi ödeme hesabını kaldırma). Randevu penceresindeki aydınlatma linki kendi alan adında `/{slug}/kvkk` yoluna gidiyor. `RequireOwnerMfa` Livewire güncellemelerinde çalışmıyor (açık sekme bir sonraki sayfa yüklemesine kadar). Superadmin KVKK talepleri listesinde tarihler UTC. Şartlar değişince hesap sahibine bildirim ya da yeniden onay yok. Esnafın panelden müşteri verisini dışa aktarması yok (müşteri Randevularım'ı kullanır). Esnaf panelinde yeni sayfa başlıkları Filament yüzünden her kelimesi büyük harfle ("KVKK Talepleri").
- **Avukata sorulacaklar:** Bütün yasal metinler (`resources/views/legal/tr/tr/`). Danışan notlarındaki sağlık verisi için açık rıza gerekir mi; veri indirmede not metninin verilmemesi yeterli mi; dijital içerikte cayma; üyelik yenileme maddesi; VERBİS, ETBİS, yurt dışı aktarım bildirimi. Ayrıntı: `docs/superpowers/kvkk-guvenlik-kontrol-listesi.md`.

## Kiracı tabloları için kalıcı kurallar (Faz 2'de eklendi)

- Her kiracı tablosunda `tenant_id` sütunu, FORCE RLS (`Rls::enable`) ve `BelongsToTenant` olmalı.
- Kiracıya ait bir üst tabloya giden her yabancı anahtar bileşik olmalı: `(tenant_id, x_id)` → `üst(tenant_id, id)`. Üst tabloda `unique(tenant_id, id)` bulunmalı.
- İki koruma testi bu kuralları denetler: `RlsCoverageTest` (RLS + FK). Yeni bir tablo kurala uymazsa test kırmızıya döner.
