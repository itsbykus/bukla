# Faz 7: Standart/Pro Özellikleri Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Paket farkları çalışır (spec §11):
- Standart ve Profesyonel esnaf kendi alan adını bağlar; SSL yalnızca doğrulanmış alan adına verilir.
- Profesyonel esnaf kendi iyzico hesabını bağlar ve %0 kesintiyle satış yapar.
- Esnaf üyelik satar ("aylık sınırsız kesim"). Her ay müşteriye yenileme linki gider.
- Esnaf müşteriye elle ödeme linki gönderir. Paket seansı kullanılınca kalan bakiye mesajı gider.
- Google Takvim bağlanır: dolu saatler müsaitlikten düşer, randevular takvime yazılır, online randevuya Meet linki açılır.
- Paket düşürülünce veri kaybolmaz.

**Architecture:**
- Paket farkları her istekte `Entitlements` ile canlı kontrol edilir. Paket düşünce yalnızca fazla personel pasife alınır, çünkü personel sınırı veritabanında da korunuyor. Diğer her şey (alan adı, kendi iyzico, üyelik satışı, "bukla ile oluşturuldu") veri değişmeden kendiliğinden kapanır.
- Üyelik, seans paketinin altyapısını kullanır. Her ödenmiş dönem bir `customer_packages` satırıdır: `starts_at`–`expires_at` arası bir ay, `sessions_total` boşsa sınırsız. Randevu, paket seansı gibi bu bakiyeden düşer.
- Ödeme linki sayfası (`/{slug}/ode/{offer}`, imzalı) üç işe yarar: üyelik yenileme, esnafın elle gönderdiği link ve sonradan müşteriye hatırlatma. Ödeme mevcut `StartCheckout::forPurchase` akışından geçer.
- Ödeme sağlayıcısı siparişe göre seçilir: `orders.provider_account` (`platform` | `own`). Kendi hesapta pazaryeri alanları yoktur, aktarım yoktur, kesinti planın `own_provider_commission_bps` değeridir.
- Google Takvim ve DNS sorgusu arayüz arkasındadır (iyzico ve WhatsApp'taki gibi). Testler ve yerel geliştirme sahtesiyle çalışır, gerçek bağlantı anahtarlar gelince denenir.

**Tech Stack:** Laravel 13, PostgreSQL 17, Filament 5, Livewire 4 + Alpine, Pest 4. Yeni paket yok: Google API'si `Http` istemcisiyle, DNS `dns_get_record` ile çağrılır.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§5 teklif türleri, §6 adresler ve görünüm, §8 online görüşme ve takvim, §9 mesaj türleri, §10 kendi ödeme altyapısı, §11 paketler, §13 alan adı ve SSL, §17 riskler)

## Global Constraints

- Faz 1–6'nın tüm kısıtları geçerli:
  - Para kuruş cinsinden `int`; zamanlar UTC'dir ve kiracının saat diliminde gösterilir.
  - Metinler `lang/tr`'de "sen" diliyle yazılır. Renkler `tokens.css`'ten gelir. Panel görünümlerindeki Tailwind sınıfları yalnızca `resources/views/filament` altında yazılır; PHP dosyasında yazılan sınıf derlenmez.
  - Kiracı tablolarında `tenant_id` + `Rls::enable` + `BelongsToTenant` + bileşik FK kuralları geçerlidir (`RlsCoverageTest`).
  - Kuyruk işleri yalnızca id taşır ve `CurrentTenant::run()` içinde çalışır.
  - Gizli anahtarlar (iyzico anahtarları, Google token'ları) `encrypted` cast ile saklanır ve hiçbir ekranda, logda ya da hata mesajında gösterilmez.
- **Paket farkları [spec §11]:**
  - Üyelik satışı: `Feature::Memberships` (Standart, Profesyonel).
  - Kendi alan adı ve "bukla ile oluşturuldu" yazısının kalkması: `Feature::CustomDomain`, `Feature::RemoveBranding` (Standart, Profesyonel).
  - Kendi iyzico hesabı: `Feature::OwnPaymentProvider` (Profesyonel). Kesinti `plans.own_provider_commission_bps` (başlangıç değeri 0).
  - Teklif türü → özellik eşlemesi tek yerde durur: `OfferType::feature(): ?Feature` (Faz 4 incelemesindeki "üç yerde" bulgusu kapanır).
- **Paket düşürme [spec §11, Builder kararı]:**
  - Aktif personel yeni sınırı aşarsa fazlası pasife alınır. Sahibin personel kaydı önce kalır, sonra en eski kayıtlar (`id` sırası). Silme yoktur.
  - Pasife alınan personelin gelecek randevuları yerinde kalır, yeni randevu alınmaz.
  - Alan adı, kendi iyzico ve üyelik satışı veri değişmeden kapanır, paket yükselince geri açılır. Ödenmiş üyelik dönemleri bitene kadar kullanılır; yenileme hatırlatması gitmez.
  - Paket yükselince pasif personel kendiliğinden aktif olmaz.
- **Üyelik [spec §5, §10; kullanıcı kararı 2026-11-23: aylık yenileme linki]:**
  - Teklif türü `membership`: fiyat (`payment_mode = full`), dönem başına seans (`session_count`, boşsa sınırsız, en fazla 100), kapsadığı hizmetler (`package_services`, en az bir hizmet).
  - Dönem bir takvim ayıdır: `starts_at` → `starts_at + 1 ay`.
  - Yeni dönem, aynı müşteri ve teklifin son döneminin bittiği andan başlar. Son dönem bitmişse ödeme anından başlar. Dönemler çakışmaz.
  - Yenileme linki dönem bitmeden `config('memberships.renewal_notice_days')` = **3** gün önce bir kez gider. Müşteri "Randevularım"dan yenileme hatırlatmasını durdurabilir.
  - Otomatik kart çekimi bu fazda yok. iyzico pazaryerinde tekrarlı çekim doğrulanınca eklenir (spec §17).
  - iyzico belgeleri (2026-11-23 okundu): "Abonelik ve kart saklama eklentileri birbirinden bağımsız çalışır ve aynı anda kullanılamaz." Platform hesabı Bukla aboneliği için Abonelik eklentisini kullandığı için müşteri kartı saklanamaz. Kayıtlı kartla çekimin (`POST /payment/auth`, `cardUserKey` + `cardToken`) pazaryeri alanlarıyla çalıştığı belgelerde yazmıyor; Non-3DS hesapta ayrıca açtırılmalı.
- **Ödeme linki:**
  - `/{slug}/ode/{offer}?c={customerId}&expires=…&signature=…` (Laravel imzalı URL). Geçerlilik `config('payments.link_ttl_days')` = **7** gün.
  - Yalnızca paket, dijital dosya ve üyelik için. Randevu hizmeti saat seçimi ister, linkle satılmaz.
  - İmza müşteriyi tanımlar, ayrıca OTP sorulmaz (Randevularım linkiyle aynı kural). Mesafeli satış onayı yine alınır.
  - Teklif pasifse ya da paketin özelliği kapalıysa sayfa "Bu teklif artık satışta değil" der, ödeme açılmaz.
- **Yeni mesaj türleri [spec §9]** (`MessageKind`, şablonlar `config/whatsapp.php` + `lang/tr/whatsapp.php`, e-posta konuları aynı düzenle):
  - `payment_link`: "Merhaba {{1}}, {{2}} sana {{3}} için ödeme linki gönderdi: {{4}}"
  - `membership_renewal`: "Merhaba {{1}}, {{2}} üyeliğin {{3}} tarihinde bitiyor. Yenilemek için: {{4}}"
  - `package_balance`: "Merhaba {{1}}, {{2}} paketinde {{3}} seans kaldı. Son gün: {{4}}."
  - Paket bakiyesi mesajı, paket seansıyla alınmış randevu `completed` olunca gider. Sınırsız üyelikte gitmez.
- **Kendi alan adı [spec §6, §13]:**
  - Kiracı başına bir alan adı (`tenant_domains`). Küçük harfe çevrilir, IDN ise punycode'a (`idn_to_ascii`) çevrilir. `config('bukla.app_domain')` ve alt alan adları kabul edilmez. Başka kiracının alan adı alınamaz (unique).
  - Sahiplik DNS TXT kaydıyla doğrulanır: ad `_bukla.{alanadı}`, değer `bukla-dogrulama={token}` (token 32 karakter rastgele).
  - Yönlendirme talimatı: CNAME → `config('bukla.custom_domain_target')`.
  - Sayfa yalnızca alan adı doğrulanmışsa ve paket `CustomDomain` içeriyorsa açılır. Değilse 404.
  - Sertifika sorgusu (Caddy on-demand TLS "ask"): `GET /internal/tls-izni?domain=…`. Doğrulanmış ve paketi uygun alan adına ya da aktif bir kiracının `{slug}.{app_domain}` adresine 200 döner, diğerlerine 404. Yalnızca `config('bukla.tls_ask_ips')` (varsayılan `127.0.0.1`, `::1`) adreslerinden çağrılabilir, diğerlerine 403.
  - Proxy kurulumu Faz 9'dadır.
- **Kendi iyzico hesabı [spec §10]:**
  - API anahtarı ve gizli anahtar `tenant_payment_accounts` tablosunda şifreli tutulur. Kaydederken iyzico'ya bir doğrulama çağrısı yapılır (`POST /payment/bin/check`, `binNumber` 8 hane: `55287900`, iyzico test kartının ilk 8 hanesi). Başarısızsa kaydedilmez, hata metni gösterilmez, yalnızca "Anahtarlar doğrulanamadı" denir.
  - Hesap bağlı ve paket uygunsa yeni siparişler `provider_account = own` olur. Sipariş kendi açıldığı hesapla kapanır, iade edilir ve kontrol edilir. Paket sonradan düşse de eski sipariş kendi hesabında kalır.
  - Kendi hesaptaki siparişte pazaryeri alanları (`subMerchantKey`, `subMerchantPrice`) gönderilmez, `payout_status = direct` olur, aktarım onayı yapılmaz. Kazançlar'da "Hesaba geçecek" ve "Aktarıldı" dışında kalır, "Bu ay kazanç"a girer. Ön muhasebede kesinti 0 ise `platform_fee` kaydı düşülmez.
  - Kendi hesapta iyzico webhook'u kullanılmaz. Sonuç ödeme dönüşünden ve mevcut `ReconcilePendingOrders` işinden gelir.
- **Google Takvim [spec §8]:**
  - Bağlantı personel başınadır. Panelde giriş yapan kullanıcı, kendine bağlı personel kaydı için kendi Google hesabını bağlar.
  - OAuth kapsamları: `https://www.googleapis.com/auth/calendar.events` ve `https://www.googleapis.com/auth/calendar.freebusy`. `access_type=offline`, `prompt=consent`. Takvim `primary`.
  - `.env`: `GOOGLE_DRIVER` (`fake` | `google`), `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`. Geri dönüş adresi `/panel/google/donus`.
  - Dolu saatler 10 dakikada bir, `booking_max_advance_days` kadar ileriye çekilir ve `external_busy_blocks` tablosuna yazılır. Müsaitlik bunları izin gibi düşer.
  - Randevu `confirmed` olunca takvime etkinlik yazılır. Ertelenince güncellenir, iptal edilince silinir. Online randevuda Meet linki oluşturulur ve `appointments.meeting_url`'e yazılır.
  - Google bağlı değilse online randevunun linki esnafın sabit linkidir: `tenant_profiles.meeting_url` (Sayfam'da girilir).
  - Google `invalid_grant` dönerse bağlantı `disconnected` olur, o personelin dolu saat blokları silinir, panelde uyarı çıkar.
- Bu fazda **olmayanlar:**
  - Üyelikte otomatik kart çekimi (iyzico doğrulaması bekliyor).
  - Birden fazla alan adı, alan adında e-posta, `www` ile çıplak alan adı arasında yönlendirme (esnaf hangisini girdiyse o açılır).
  - PayTR ve diğer sağlayıcılar (Faz 10).
  - Google dışında takvim (Outlook, iCloud).
  - Caddy/Coolify proxy kurulumu (Faz 9).

## Review Focus

1. **Başkasının alan adını almak:** Esnaf, başka kiracının ya da `bukla.app`'in alt alan adını girer, ya da TXT kaydı olmadan "Doğrula"ya basar. Reddedilmeli; sertifika sorgusu doğrulanmamış alan adına 404 vermeli. Testler Task 5'te: `refuses a domain that belongs to someone else or to the platform`, `answers the TLS ask only for verified and entitled domains`.
2. **Kendi hesaptaki siparişin yanlış hesaptan iadesi:** Profesyonel esnafın kendi iyzico'suyla alınmış sipariş iade edilir. İade platform hesabından değil esnafın hesabından gitmeli, paket düşmüş olsa bile. Test Task 6'da: `refunds an own-account order through the tenant's own account, even after a downgrade`.
3. **Üyeliği erken ya da geç yenilemek:** Müşteri yenileme linkine dönem bitmeden iki kez tıklayıp öder, ya da dönem bittikten bir hafta sonra öder. Dönemler çakışmamalı ve boşluk bırakmamalı. Test Task 2'de: `chains renewal periods without overlap`.
4. **Paket düşünce gelecek randevular:** Profesyonel'den Başlangıç'a düşen esnafın pasife alınan personelinin yarınki randevusu yerinde kalmalı, o personele yeni randevu alınmamalı. Test Task 1'de: `keeps the future appointments of deactivated staff`.
5. **Google bağlantısı koptuğunda:** Token iptal edilir. Eski dolu saat blokları müsaitliği sonsuza dek kapatmamalı, randevu alma durmamalı, hata yukarı çıkmamalı. Test Task 8'de: `drops busy blocks and marks the connection when Google refuses the token`.

---

## Dosya yapısı

```
app/
  Billing/ApplyPlanLimits.php
  Memberships/{MembershipPeriods,SendRenewalReminders}.php
  Payments/PaymentGateways.php                       # sipariş/kiracıya göre sağlayıcı
  Payments/Iyzico/IyzicoGateway.php                  # pazaryeri alanları isteğe bağlı
  Domains/{DnsResolver,SystemDnsResolver,FakeDnsResolver,VerifyDomain}.php
  Google/{GoogleCalendar,HttpGoogleCalendar,FakeGoogleCalendar,SyncBusyBlocks,SyncAppointmentEvent}.php
  Models/{TenantDomain,TenantPaymentAccount,GoogleConnection,ExternalBusyBlock}.php
  Http/Controllers/{PaymentLinkController,TlsAskController,GoogleOAuthController}.php
  Http/Middleware/ResolveCustomDomain.php
  Filament/Esnaf/Pages/{DomainSettings,OwnPaymentSettings,GoogleCalendarSettings}.php
  Livewire/PaymentLinkSheet.php
config/memberships.php
lang/tr/{domains,memberships,google}.php
```

---

### Task 1: Paket düşürme kuralları ve tek özellik eşlemesi

**Files:**
- Create: `app/Billing/ApplyPlanLimits.php`
- Modify: `app/Enums/OfferType.php`, `app/Models/Tenant.php` (`changePlan`), türü özelliğe eşleyen üç yer (`grep -rn "Feature::SessionPackages\|Feature::DigitalProducts" app` ile bulunur), `app/Http/Controllers/PublicPageController.php`
- Test: `tests/Feature/PlanDowngradeTest.php`

**Interfaces:**
- Produces:
  - `OfferType::feature(): ?Feature` — Service → null, Package → SessionPackages, Digital → DigitalProducts, Membership → Memberships.
  - `Offer::scopeSellable(Builder $q, Tenant $tenant)` — aktif ve türünün özelliği pakette açık olan teklifler. Mağaza, satın alma ve ödeme linki bunu kullanır.
  - `ApplyPlanLimits::handle(Tenant $tenant): int` — fazla aktif personeli pasife alır, pasife alınan sayıyı döner. `Tenant::changePlan()` kaydettikten sonra çağırır.

- [x] **Step 1: Write the failing tests**
  - `it('deactivates staff above the new limit, owner first kept')`: Profesyonel, 3 aktif personel (biri sahibin) → `changePlan('baslangic')` → yalnızca sahibin personeli aktif, `ApplyPlanLimits` 2 döner, hiçbir satır silinmez.
  - `it('keeps the future appointments of deactivated staff')`: pasife alınan personelin yarınki randevusu `confirmed` kalır; `AvailabilityService::slots` o personel için boş döner.
  - `it('does not reactivate staff on upgrade')`
  - `it('hides membership offers and shows the branding after a downgrade')`: Standart → Başlangıç; mağazada üyelik kartı yok, sayfada "bukla ile oluşturuldu" var. Profesyonel'de ikisi de tersi.
  - `it('maps every offer type to one feature')`: `OfferType::cases()` için `feature()` beklenen eşleme.
- [x] **Step 2:** Run: `php artisan test tests/Feature/PlanDowngradeTest.php` → Expected: FAIL
- [x] **Step 3: Implement** — `ApplyPlanLimits` pasife alma işini tek UPDATE ile yapar; personel sınırı tetikleyicisi yalnızca aktifleşmeyi engellediği için pasife alma serbesttir. Üç eşleme yeri `OfferType::feature()` ve `Offer::sellable()` kullanacak şekilde değişir.
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: paket düşürme kuralları, teklif türü → özellik tek yerde"`

---

### Task 2: Üyelik teklifi

**Files:**
- Create: `app/Memberships/MembershipPeriods.php`, `config/memberships.php`, `lang/tr/memberships.php`, migration `2026_11_28_000001_create_membership_columns.php`
- Modify: `app/Filament/Esnaf/Resources/Offers/Schemas/OfferForm.php` (`TYPES`'a Membership), `app/Models/CustomerPackage.php` (`usableFor`, `remaining`), `app/Payments/Checkout/FulfilPurchase.php`, mağaza kartı görünümü ("Abone ol"), `app/Livewire/MyBookings.php` + görünümü (aktif üyelikler), `app/Filament/Esnaf/Resources/Customers/RelationManagers/PackagesRelationManager.php` (üyelik dönemleri de listelenir)
- Test: `tests/Feature/MembershipTest.php`

**Interfaces:**
- Consumes: `Offer::sellable()` (Task 1).
- Produces:
  - Migration: `customer_packages.starts_at` (timestampTz, null olabilir; paketlerde null) ve `renewal_stopped_at`; `sessions_total` null olabilir (sınırsız); `offers_type_fields` CHECK'ine üyelik kuralı: `type <> 'membership' OR (payment_mode = 'full' AND (session_count IS NULL OR session_count BETWEEN 1 AND 100))`.
  - `MembershipPeriods::next(Offer $membership, Customer $customer, CarbonImmutable $paidAt): array{0: CarbonImmutable, 1: CarbonImmutable}` — yeni dönemin başı ve sonu (Global Constraints kuralı).
  - `CustomerPackage::isMembership(): bool`, `CustomerPackage::scopeCurrentMemberships(Builder $q, CarbonImmutable $at)`.
  - `CustomerPackage::scopeUsableFor` artık `starts_at` boş ya da `<= $at` şartını ve sınırsız bakiyeyi (`sessions_total IS NULL`) kapsar.

- [x] **Step 1: Write the failing tests**
  - `it('sells a membership and books covered services from it')`: Standart esnaf, ₺1.500 "Aylık sınırsız kesim" (sınırsız, "Saç kesimi"ni kapsar) → mağazada "Abone ol" → ödeme → `customer_packages` satırı: `starts_at` = ödeme anı, `expires_at` = +1 ay, `sessions_total` null. Aynı müşteri "Saç kesimi" randevusunu ödemesiz alır, `customer_package_id` dolu; kapsamadığı hizmette bakiye kullanılmaz.
  - `it('chains renewal periods without overlap')`: 10 Ocak'ta ödenen dönem 10 Şubat'ta biter. 5 Şubat'ta iki kez yenileme ödenir → dönemler 10 Şubat–10 Mart ve 10 Mart–10 Nisan. 20 Nisan'da ödenen yenileme 20 Nisan'da başlar.
  - `it('does not use a period before it starts')`: 10 Şubat'tan önceki bir randevu ikinci dönemden düşmez.
  - `it('counts sessions per period when the membership is limited')`: dönem başı 4 seans; 5. randevu bakiyeden düşmez, normal ödemeye gider.
  - `it('refuses a membership offer on Başlangıç')`: form türü göstermez; `Offer::sellable` dışında kalır.
  - `it('lists active memberships on Randevularım')`: ad, dönem sonu, kalan seans ya da "Sınırsız".
- [x] **Step 2:** Run: `php artisan test tests/Feature/MembershipTest.php` → Expected: FAIL
- [x] **Step 3: Implement** — Teklif formunda paketin "kapsanan hizmetler" alanı (`package_services`) üyelikte de görünür ve zorunludur; seans alanı üyelikte boş bırakılabilir ("Sınırsız"). `FulfilPurchase` üyelikte `MembershipPeriods::next` ile dönemi yazar. Dönem hesabı aynı müşteri+teklif için `lockForUpdate` altında yapılır (iki eşzamanlı ödeme aynı başlangıcı almasın).
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: üyelik teklifi (aylık dönem, kapsanan hizmetler, sınırsız ya da sayılı seans)"`

---

### Task 3: Ödeme linki sayfası ve esnafın elle gönderdiği link

**Files:**
- Create: `app/Http/Controllers/PaymentLinkController.php`, `app/Livewire/PaymentLinkSheet.php` + görünümü
- Modify: `routes/web.php` (slug ve alt alan adı gruplarına `/ode/{offer}`), `app/Messaging/MessageKind.php` (`PaymentLink`), `config/whatsapp.php`, `lang/tr/whatsapp.php`, e-posta konuları, `app/Filament/Esnaf/Resources/Customers/Pages/EditCustomer.php` (başlık aksiyonu "Ödeme linki gönder")
- Test: `tests/Feature/PaymentLinkTest.php`

**Interfaces:**
- Consumes: `Offer::sellable()` (Task 1), `StartCheckout::forPurchase(Offer, Customer, string $consentText, string $ip)`, `CustomerMessenger::dispatch`.
- Produces:
  - `Customer::paymentLinkUrl(Tenant $tenant, Offer $offer): string` — imzalı, `config('payments.link_ttl_days')` gün geçerli. Rota adı `public.pay` (alt alan adında `public.sub.pay`).
  - `PaymentLinkSheet` (Livewire): teklif özeti, mesafeli satış onayı, "Öde". Ödeme dönüşü mevcut sonuç sayfasına gider.
  - Panel aksiyonu: teklif seçimi (yalnızca satılabilir paket/dijital/üyelik), gönderince `MessageKind::PaymentLink` parametreleri `[müşteri adı, işletme adı, teklif adı, link]`.

- [x] **Step 1: Write the failing tests**
  - `it('pays a package through a signed link without an OTP')`: link → sayfa teklif adını ve fiyatını gösterir → onay + "Öde" → sipariş `paid` olunca bakiye açılır.
  - `it('refuses an expired or tampered link')`: süresi geçmiş → 403; `c` değiştirilmiş → 403.
  - `it('says the offer is no longer for sale')`: teklif pasif ya da özelliği kapalı → sayfa açılır, "Bu teklif artık satışta değil", ödeme düğmesi yok.
  - `it('does not offer services through a link')`: hizmet teklifi için link üretilmez (aksiyon listesinde yok), elle yazılmış hizmet linki 404.
  - `it('sends the link from the customer page')`: owner aksiyonu çalıştırır → `customer_messages`'ta `payment_link` kaydı, parametrelerde imzalı link. Personel aksiyonu görmez.
- [x] **Step 2:** Run: `php artisan test tests/Feature/PaymentLinkTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: imzalı ödeme linki sayfası, esnafın müşteriye elle gönderdiği link"`

---

### Task 4: Üyelik yenileme hatırlatması ve paket bakiyesi mesajı

**Files:**
- Create: `app/Memberships/SendRenewalReminders.php`
- Modify: `app/Messaging/MessageKind.php` (`MembershipRenewal`, `PackageBalance`), `config/whatsapp.php`, `lang/tr/whatsapp.php`, `app/Messaging/AppointmentObserver.php` (completed → bakiye mesajı), `app/Livewire/MyBookings.php` + görünümü ("Hatırlatmayı durdur"), `routes/console.php` (günlük 09.00 İstanbul)
- Test: `tests/Feature/MembershipRenewalTest.php`

**Interfaces:**
- Consumes: `CustomerPackage::currentMemberships` (Task 2), `Customer::paymentLinkUrl` (Task 3).
- Produces: `SendRenewalReminders::handle(?CarbonImmutable $now = null): int` — gönderilen hatırlatma sayısı. Her kiracı `CurrentTenant::run` içinde. Dedupe anahtarı `renewal:{customer_package_id}`.

- [x] **Step 1: Write the failing tests**
  - `it('sends one renewal link three days before the period ends')`: dönem 10 Şubat'ta biter. 6 Şubat'ta 0, 7 Şubat'ta 1, 8 Şubat'ta yine 0 mesaj gider. Parametrelerde teklif adı, "10 Şubat" ve imzalı link var.
  - `it('skips memberships already renewed, stopped or no longer sold')`: sonraki dönemi ödenmiş, `renewal_stopped_at` dolu, ya da paket Başlangıç'a düşmüş → mesaj yok.
  - `it('lets the customer stop renewal reminders')`: Randevularım'da "Hatırlatmayı durdur" → `renewal_stopped_at` dolar; dönem sonuna kadar bakiye kullanılabilir.
  - `it('tells the customer the package balance after a completed session')`: 4 seanslık paketten alınan randevu `completed` → `package_balance` mesajı parametreleri `[ad, paket adı, '3', son gün]`. Aynı randevu tekrar kaydedilince ikinci mesaj yok. Sınırsız üyelikte mesaj yok.
  - `it('rejects a malformed reschedule date with a validation error')`: Faz 4 açık bulgusu; Randevularım'da bozuk tarih 500 değil hata mesajı verir.
- [x] **Step 2:** Run: `php artisan test tests/Feature/MembershipRenewalTest.php` → Expected: FAIL
- [x] **Step 3: Implement** — Yeni şablonlar `bukla:whatsapp-platform-templates` ve kiracı şablon eşitlemesine kendiliğinden girer (şablon listesi `config/whatsapp.php`'den okunuyor); bunu bir testle doğrula.
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: üyelik yenileme hatırlatması, paket bakiyesi mesajı"`

---

### Task 5: Kendi alan adı ve sertifika izni

**Files:**
- Create: `app/Domains/{DnsResolver,SystemDnsResolver,FakeDnsResolver,VerifyDomain}.php`, `app/Models/TenantDomain.php`, `app/Http/Middleware/ResolveCustomDomain.php`, `app/Http/Controllers/TlsAskController.php`, `app/Filament/Esnaf/Pages/DomainSettings.php` + görünümü, `lang/tr/domains.php`, migration `2026_11_28_000002_create_tenant_domains.php`
- Modify: `routes/web.php` (özel alan adı rota grubu: `/`, `/magaza`, `/randevularim`, `/ode/{offer}`), `config/bukla.php` (`custom_domain_target`, `tls_ask_ips`), `app/Providers/AppServiceProvider.php` (`DnsResolver` bağlama), `app/Filament/Esnaf/Pages/Today.php` (link doğrulanmış alan adını gösterir), `.env.example`
- Test: `tests/Feature/CustomDomainTest.php`

**Interfaces:**
- Produces:
  - `tenant_domains`: `tenant_id` (unique), `domain` (unique), `token`, `verified_at`, `last_checked_at`. RLS'li kiracı tablosu. TLS sorgusu ve alan adı çözümü kiracı bağlamı dışında çalışır; bu iki okuma `Rls::bypass(fn () => …)` içinde yalnızca `domain`, `tenant_id`, `verified_at` sütunlarını okur.
  - `DnsResolver::txt(string $name): list<string>`; `FakeDnsResolver::set(string $name, list<string> $values)`.
  - `VerifyDomain::handle(TenantDomain $domain): bool`
  - `TenantDomain::normalize(string $input): ?string` — küçük harf, punycode, şema/yol/port atılır; geçersizse null.
  - `Tenant::publicUrl(): string` — doğrulanmış ve paketi uygun alan adı varsa `https://{domain}`, yoksa `route('public.bio')`.

- [x] **Step 1: Write the failing tests**
  - `it('adds, verifies and serves a custom domain')`: Standart esnaf `Salon.Example.com/` girer → `salon.example.com` kaydedilir, ekranda TXT adı/değeri ve CNAME hedefi görünür. TXT yokken "Doğrula" → doğrulanmadı. `FakeDnsResolver` TXT'yi verince doğrulanır. `GET http://salon.example.com/` esnafın Bio sayfasını, `/magaza` mağazayı açar.
  - `it('refuses a domain that belongs to someone else or to the platform')`: başka kiracının alan adı, `bukla.app`, `x.bukla.app`, `localhost`, IP adresi → form hatası.
  - `it('answers the TLS ask only for verified and entitled domains')`: doğrulanmış → 200; doğrulanmamış → 404; esnaf Başlangıç'a düşmüş → 404; aktif kiracının `slug.bukla.app` adresi → 200, olmayan slug → 404; `127.0.0.1` dışından istek → 403.
  - `it('stops serving the domain after a downgrade')`: Başlangıç'a düşünce alan adı 404; `bukla.app/{slug}` çalışmaya devam eder.
  - `it('shows the custom domain on the Bugün screen')`
- [x] **Step 2:** Run: `php artisan test tests/Feature/CustomDomainTest.php` → Expected: FAIL
- [x] **Step 3: Implement** — Özel alan adı grubu, `app_domain`, alt alan adları ve `APP_URL` hostu dışındaki her hostu yakalar (rota `where` deseni config'den kurulur). `ResolveCustomDomain`, `ResolvePublicTenant` ile aynı bağlamı kurar (kiracı, RLS, dil).
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: kendi alan adı (DNS TXT doğrulaması), sertifika izni ucu"`

---

### Task 6: Kendi iyzico hesabı

**Files:**
- Create: `app/Payments/PaymentGateways.php`, `app/Models/TenantPaymentAccount.php`, `app/Filament/Esnaf/Pages/OwnPaymentSettings.php`, migration `2026_11_28_000003_create_tenant_payment_accounts.php`
- Modify: `app/Payments/Iyzico/{IyzicoClient,IyzicoGateway}.php` (anahtarla kurulum, pazaryeri alanları isteğe bağlı, `verifyCredentials()`), `app/Payments/PaymentGateway.php`, `app/Payments/Fake/FakeGateway.php`, `app/Payments/Checkout/{StartCheckout,CompleteCheckout}.php`, `app/Payments/{RefundOrder,ReconcilePendingOrders,ApproveDuePayouts}.php`, `app/Enums/PayoutStatus.php` (`Direct`), `app/Panel/Earnings.php`, `app/Accounting/RecordOrderEntries.php`, `lang/tr/payouts.php`
- Test: `tests/Feature/OwnPaymentAccountTest.php`

**Interfaces:**
- Produces:
  - `orders.provider_account` (`platform` | `own`, varsayılan `platform`).
  - `tenant_payment_accounts`: `tenant_id` (unique), `provider` (`iyzico`), `api_key` ve `secret_key` (`encrypted`), `verified_at`. RLS'li.
  - `PaymentGateway::verifyCredentials(): bool`
  - `PaymentGateways::forTenant(Tenant $tenant): array{0: PaymentGateway, 1: string}` — kullanılacak sağlayıcı ve `provider_account`. Kendi hesap yalnızca doğrulanmış hesap + `OwnPaymentProvider` ile.
  - `PaymentGateways::forOrder(Order $order): PaymentGateway` — siparişin açıldığı hesap, paket değişse de.
  - `CheckoutRequest::$subMerchantKey` ve `$subMerchantPrice` null olabilir; null iken iyzico isteğine eklenmez.

- [x] **Step 1: Write the failing tests**
  - `it('saves own iyzico keys only after the provider accepts them')`: sahte sağlayıcı reddeder → kaydedilmez, "Anahtarlar doğrulanamadı"; kabul eder → kaydedilir, sayfada anahtar değeri yok (yalnızca son 4 hane). Standart pakette sayfa 403.
  - `it('charges through the own account with no commission')`: Profesyonel + bağlı hesap → ₺450 sipariş `provider_account = own`, `commission_minor = 0`, `to_tenant_minor = 45000`, ödeme isteğinde pazaryeri alanı yok, PayoutProfile olmadan da çalışır, `payout_status = direct`.
  - `it('refunds an own-account order through the tenant's own account, even after a downgrade')`: sipariş sonrası Başlangıç'a düşer → iade esnafın sahte hesabından gider, platform hesabına çağrı yok.
  - `it('keeps own-account money out of payouts')`: `ApproveDuePayouts` bu siparişe dokunmaz; Kazançlar'da "Hesaba geçecek" ₺0, "Bu ay kazanç" ₺450; ön muhasebede `sales` var, `platform_fee` yok.
  - `it('falls back to the marketplace when the own account is removed')`: hesap silinince yeni sipariş `platform`.
- [x] **Step 2:** Run: `php artisan test tests/Feature/OwnPaymentAccountTest.php` → Expected: FAIL
- [x] **Step 3: Implement** — `PaymentGateway` artık container'dan doğrudan değil `PaymentGateways` üzerinden alınır. Platform sağlayıcısı (`PaymentGateway` bağlaması) Faz 3'teki gibi kalır; kendi hesap için `IyzicoGateway` anahtarlarla kurulur, `payments.driver = fake` iken `FakeGateway` örneği döner. Webhook denetleyicisi yalnızca `platform` siparişlerini işler.
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: Profesyonel pakette kendi iyzico hesabı (%0 kesinti)"`

---

### Task 7: Google hesabı bağlama

**Files:**
- Create: `app/Google/{GoogleCalendar,HttpGoogleCalendar,FakeGoogleCalendar,GoogleError}.php`, `app/Models/GoogleConnection.php`, `app/Http/Controllers/GoogleOAuthController.php`, `app/Filament/Esnaf/Pages/GoogleCalendarSettings.php`, `lang/tr/google.php`, migration `2026_11_28_000004_create_google_tables.php`
- Modify: `config/services.php` (`google`), `app/Providers/AppServiceProvider.php`, `routes/web.php`, `.env.example`
- Test: `tests/Feature/GoogleConnectTest.php`

**Interfaces:**
- Produces:
  - `google_connections`: `tenant_id`, `staff_member_id` (unique, bileşik FK), `google_email`, `refresh_token` (`encrypted`), `status` (`connected` | `disconnected`), `last_error`, `last_synced_at`. RLS'li.
  - `GoogleCalendar` arayüzü:
    - `authUrl(string $state): string`
    - `exchangeCode(string $code): array{refresh_token: string, email: string}`
    - `busy(string $refreshToken, CarbonImmutable $from, CarbonImmutable $to): list<array{0: CarbonImmutable, 1: CarbonImmutable}>`
    - `upsertEvent(string $refreshToken, ?string $eventId, array $event): array{id: string, meet_url: ?string}` — `$event`: `summary`, `start`, `end` (UTC), `meet` (bool)
    - `deleteEvent(string $refreshToken, string $eventId): void`
    - Token geçersizse `GoogleError` (`isRevoked(): bool`) fırlatır.
  - Rotalar: `GET /panel/google/baglan` (giriş + kiracı + bağlı personel gerekli) ve `GET /panel/google/donus`. `state`, oturumda saklanan rastgele değer + kiracı + personel id'sidir; eşleşmezse 403.

- [x] **Step 1: Write the failing tests**
  - `it('connects the signed-in user\'s Google account to their staff member')`: "Bağla" → Google adresine yönlenir (sahte sürücüde doğrudan dönüş) → `google_connections` satırı `connected`, e-posta görünür, token ekranda yok.
  - `it('refuses a callback with a wrong state')`: farklı `state` → 403, kayıt yok.
  - `it('refuses to connect without a linked staff member')`
  - `it('disconnects and forgets the token')`: "Bağlantıyı kaldır" → satır silinir, o personelin dolu saat blokları ve etkinlik bağları silinir.
- [x] **Step 2:** Run: `php artisan test tests/Feature/GoogleConnectTest.php` → Expected: FAIL
- [x] **Step 3: Implement** — `HttpGoogleCalendar` yalnızca Google'ın OAuth ve Calendar v3 uçlarını `Http` ile çağırır (`oauth2.googleapis.com/token`, `www.googleapis.com/calendar/v3/freeBusy`, `.../calendars/primary/events?conferenceDataVersion=1`). Access token her çağrıda refresh token'dan alınır ve 50 dakika önbelleğe yazılır. Gerçek API ile deneme anahtarlar gelince yapılır; doğrulanacaklar `bukla:google-smoke` komutunun çıktısında listelenir (WhatsApp smoke komutu gibi).
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: personel başına Google hesabı bağlama (OAuth)"`

---

### Task 8: Takvim senkronu, Meet ve sabit görüşme linki

**Files:**
- Create: `app/Google/{SyncBusyBlocks,SyncAppointmentEvent}.php`, `app/Models/ExternalBusyBlock.php`
- Create (ek): migration `2026_11_28_000005_create_calendar_sync_tables.php` (`external_busy_blocks`, `appointments.google_event_id`, `appointments.meeting_url`, `tenant_profiles.meeting_url`)
- Modify: `app/Booking/AvailabilityService.php` (`busyIntervals`), `app/Messaging/AppointmentObserver.php` (onay/erteleme/iptal → etkinlik işi), `app/Filament/Esnaf/Pages/EditPage.php` (sabit link alanı), `app/Livewire/MyBookings.php` görünümü ve panel randevu listesi (görüşme linki), `routes/console.php` (10 dakikada bir)
- Test: `tests/Feature/GoogleSyncTest.php`

**Interfaces:**
- Consumes: `GoogleCalendar`, `GoogleConnection` (Task 7).
- Produces:
  - `external_busy_blocks`: `tenant_id`, `staff_member_id`, `starts_at`, `ends_at`. RLS'li.
  - `SyncBusyBlocks::handle(GoogleConnection $c, ?CarbonImmutable $now = null): void` — personelin bloklarını tek işlemde siler ve yeniden yazar.
  - `SyncAppointmentEvent` kuyruk işi (`int $appointmentId, string $tenantId`).
  - `Appointment::meetingUrl(): ?string` — `meeting_url` doluysa o, yoksa online randevuda `tenant_profiles.meeting_url`, yüz yüzede null.

- [x] **Step 1: Write the failing tests**
  - `it('removes Google busy times from the offered slots')`: sahte takvimde yarın 14.00–15.00 dolu → senkron sonrası 14.00 ve 14.30 sunulmaz, 15.00 sunulur.
  - `it('writes, moves and deletes the calendar event with the appointment')`: onay → etkinlik oluşur, `google_event_id` dolu; erteleme → aynı id güncellenir; iptal → silinir.
  - `it('opens a Meet link for an online appointment')`: online randevu → `meeting_url` Meet linki; Randevularım'da ve panel listesinde görünür. Yüz yüzede Meet açılmaz.
  - `it('uses the fixed meeting link when Google is not connected')`: `tenant_profiles.meeting_url` dolu, Google yok → `Appointment::meetingUrl()` o link.
  - `it('drops busy blocks and marks the connection when Google refuses the token')`: senkronda `GoogleError` (revoked) → bağlantı `disconnected`, bloklar silinir, slotlar yeniden açılır, iş hata fırlatmaz; panelde uyarı görünür.
- [x] **Step 2:** Run: `php artisan test tests/Feature/GoogleSyncTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: Google Takvim senkronu (dolu saatler, etkinlikler, Meet), sabit görüşme linki"`

---

### Task 9: Zil, bulunduğun işletmenin bildirimlerini gösterir

**Files:**
- Create: `app/Livewire/TenantDatabaseNotifications.php`
- Modify: `app/Notifications/PanelNotification.php` (`toDatabase` verisine `tenant_id`), `app/Providers/Filament/EsnafPanelProvider.php` (`databaseNotifications(livewireComponent: …)`)
- Test: `tests/Feature/PanelNotificationsTest.php` (ek test)

**Interfaces:**
- Produces: `TenantDatabaseNotifications` Filament'in `DatabaseNotifications` bileşenini genişletir; bildirim sorgusunu `data->>'tenant_id'` = geçerli kiracıyla süzer.

- [x] **Step 1: Write the failing test** — `it('shows only the current business in the bell')`: iki işletmenin sahibi; A'da yeni randevu, B'de satış → A panelinde zil yalnızca randevuyu, B'de yalnızca satışı sayar ve listeler.
- [x] **Step 2:** Run: `php artisan test tests/Feature/PanelNotificationsTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "fix: zil yalnızca bulunduğun işletmenin bildirimlerini gösterir"`

---

### Task 10: Faz kapısı

**Files:**
- Modify: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`

- [x] **Step 1: Tarayıcı denemesi** (yerel, 390 px ve masaüstü, kuyruk işçisi açık). Denenecek akışlar:
  1. Standart esnaf üyelik tanımlar → müşteri "Abone ol" ile öder → üyelikle randevu alır → Randevularım'da üyelik görünür.
  2. Esnaf müşteri sayfasından ödeme linki gönderir → link açılır → ödeme.
  3. Alan adı ekleme ekranı: TXT ve CNAME talimatı okunaklı; `/etc/hosts` ile yerel alan adı doğrulanmış (sahte DNS) sayfayı açar.
  4. Profesyonel esnaf kendi iyzico anahtarlarını girer (sahte sürücü) → satış Kazançlar'da "Kendi hesabın" olarak görünür.
  5. Google bağlama ekranı (sahte sürücü) ve online randevuda görüşme linki.
  6. Profesyonel → Başlangıç: personel pasif, üyelik kartı ve alan adı kapalı, alt yazı görünür.
- [x] **Step 2:** Run: `npm run build && php artisan test` → Expected: tüm testler PASS. Run: `vendor/bin/pint --test` → Expected: temiz.
- [x] **Step 3:** Fazın tamamı incelenir (kullanıcı istemedikçe ajan açılmadan kendi incelemesi). Bulgular düzeltilir, ertelenen küçükler ledger'a yazılır.
- [x] **Step 4:** Kutular `[x]` yapılır. `git tag faz-07-tamam`. `PROGRESS.md`'de Faz 7 tamamlandı, Faz 8 onay bekliyor olur. Kullanıcının işlerine Google Cloud OAuth istemcisi ve Google uygulama doğrulaması (takvim kapsamları hassas kapsamdır, onay haftalar sürebilir) eklenir.
- [x] **Step 5: Commit** — `git commit -m "docs: faz 7 tamamlandı"`. Ardından **DUR**: kullanıcıya özet verilir ve "devam" beklenir.
