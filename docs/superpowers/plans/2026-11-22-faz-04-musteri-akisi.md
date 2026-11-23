# Faz 4: Müşteri Akışı Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Müşteri hesap açmadan alışveriş yapar. Telefonunu tek kullanımlık kodla doğrular, seans paketi ve dijital dosya satın alır, paketinden seans kullanır, "Randevularım" sayfasından randevusunu esnafın kurallarına göre iptal eder ya da erteler ve dosyasını süreli linkle indirir.

**Architecture:**
- **OTP:** Uygulama yalnızca `OtpSender` arayüzünü görür. Bu fazda `log` (geliştirme) ve `array` (test) sürücüleri var, WhatsApp sürücüsü Faz 5'te eklenir. Kod önbellekte (cache) özetlenmiş (hash) olarak durur. Doğrulanan numara şifreli bir çerezde 30 gün hatırlanır.
- **Satın alma:** Faz 3'teki ödeme akışı randevusuz siparişleri de kapsayacak şekilde genişler. `orders.appointment_id` zaten boş olabiliyor. Ödeme onaylanınca `FulfilPurchase` teklif türüne bakar: paketse bakiye açar, dijital dosyaysa teslim e-postasını gönderir.
- **İptal ve erteleme:** Esnaf paneli ve müşteri aynı iki eylemi kullanır: `CancelAppointment` ve `RescheduleAppointment`. Kurallar kiracı ayarıdır. Bu, Faz 3'ten kalan M2'yi de kapatır (çift tıklamada 500, iade ile iptalin aynı işlemde olmaması).
- **Randevularım:** Kiracı sayfası altında bir Livewire sayfası. İmzalı link telefonu önceden doldurur, ama içerik her durumda telefon doğrulamasıyla açılır.

**Tech Stack:** Laravel 13, PostgreSQL 17, Filament 5, Livewire 4 + Alpine, Pest 4. Yeni composer paketi yok.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§5 teklif türleri ve müşteri, §7 satın alma akışı, iptal/erteleme, iade; §13 dosyalar ve istek sınırı)

**Yol haritası:** `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`

## Global Constraints

- Faz 1–3'ün tüm kısıtları geçerli:
  - Yalnızca yerel git kullanılır.
  - Para kuruş cinsinden `int`, oranlar bps, zamanlar UTC'dir.
  - Metinler `lang/tr`'de durur ve "sen" diliyle yazılır. Renkler `docs/brand/tokens.css`'ten gelir.
  - Sipariş sonucu yalnızca `CompleteCheckout` üzerinden ve iyzico'dan yeniden sorgulanarak değişir.
- Her yeni kiracı tablosu şu kurallara uyar: `tenant_id`, `Rls::enable`, `BelongsToTenant`, üst tabloya bileşik FK. `RlsCoverageTest` yeşil kalmalı.
- **Yeni dış bağımlılık yok.** S3 sürücüsü Faz 9'da eklenir. Dijital dosyalar `config('bukla.digital_disk')` (varsayılan `local`, yani `storage/app/private`) üzerinde durur ve hiçbir zaman `public` diske yazılmaz.
- **Sabit değerler** `config/bukla.php` içinde durur:

  | Ayar | Değer | Anlamı |
  |---|---|---|
  | `otp.driver` | env `OTP_DRIVER`, varsayılan `log` | `log` \| `array`. Üretimde ikisi de reddedilir, Faz 5'te `whatsapp` gelir |
  | `otp.length` | 6 | Kod hane sayısı |
  | `otp.ttl_minutes` | 5 | Kodun geçerlilik süresi |
  | `otp.max_attempts` | 5 | Bir koda en fazla yanlış deneme |
  | `otp.sends_per_phone` | 3 / 10 dk | Numara başına gönderim sınırı |
  | `otp.sends_per_ip` | 10 / saat | IP başına gönderim sınırı |
  | `otp.remember_days` | 30 | Doğrulanmış numaranın aynı cihazda hatırlanma süresi [Builder §18] |
  | `digital_disk` | env `DIGITAL_DISK`, varsayılan `local` | Dijital dosyaların diski |
  | `download_link_hours` | 72 | İndirme linkinin geçerlilik süresi |
  | `digital_max_kb` | 51200 | En büyük dosya boyutu (50 MB) |

- `.env.example`'a değersiz eklenecekler: `OTP_DRIVER`, `DIGITAL_DISK`. `phpunit.xml`'e `OTP_DRIVER=array` eklenir.
- **Kiracı ayarlarının varsayılanları** (esnaf panelinde Sayfam → Randevu ayarları):
  - `cancel_notice_hours` = 24 (0–168). Bu süreden önce yapılan iptal ücretsizdir.
  - `reschedule_max` = 1 (0–5). 0 olursa müşteri erteleyemez.
- **Paket ve dijital dosya her zaman tam ödemelidir.** Bunlar ancak `canAcceptPayments()` ve `Entitlements::can(SessionPackages|DigitalProducts)` doğruysa satılır. Üyelik (`membership`) bu fazda oluşturulamaz (Faz 7).
- **Telefon doğrulandıktan sonra** müşteri kaydında boş olmayan e-posta güncellenir. Ad hâlâ yalnızca boşsa yazılır (esnafın kaydı korunur).
- Bu fazda **WhatsApp yok** (Faz 5). Onay mesajının yerine "tamam" ekranı "Randevularım" linkini gösterir. Dijital teslim, müşteri e-posta verdiyse e-postayla da gider (`MAIL_MAILER=log` yerelde).
- Bu fazda olmayanlar: esnafın elle paket tanımlaması, paket iadesi ve kazançlar ekranı (Faz 6), üyelik satışı (Faz 7), KVKK silme ve erişim talebi (Faz 8).

## Review Focus

1. **Kod tahmini ve numara yoklama:** Biri bir numaraya kod isteyip tahmin eder ya da hangi numaraların müşteri olduğunu yoklar.
   - 5 yanlış denemeden sonra kod geçersiz olmalı.
   - Gönderim sınırlı olmalı.
   - Kayıtlı ve kayıtsız numaraya aynı yanıt dönmeli.
   - Testler Task 1'de: `burns the code after five wrong attempts`, `throttles sending per phone and per ip`. Test Task 7'de: `answers the same for unknown phones`.
2. **Son seansın iki kez harcanması:** Aynı paketin son seansıyla iki randevu aynı anda alınır. Biri başarılı olmalı, diğeri "paketinde seans kalmadı" görmeli, bakiye eksiye düşmemeli. Test Task 4'te: `never spends more sessions than the package has`.
3. **Geç iptal:** Müşteri, esnafın iptal süresinden sonra iptal eder. Randevu iptal olur, ama iade yapılmaz ve paket seansı geri gelmez. Süreden önce iptalde tam iade yapılır ve seans geri gelir. İade iyzico'da hata verirse randevu iptal edilmez. Testler Task 6'da: `cancels late without a refund`, `refunds fully and returns the session when cancelled in time`, `keeps the appointment when the refund fails`.
4. **Başkasının randevusunu görmek:**
   - Başka bir kiracının imzalı linki, imzası bozulmuş link ya da doğrulanmamış numara hiçbir randevu göstermemeli.
   - Doğrulanmış numara yalnızca bu kiracıdaki kendi kayıtlarını görmeli.
   - İptal ve erteleme eylemleri başka bir müşterinin randevu id'siyle çağrılamamalı.
   - Testler Task 7'de: `shows only the verified customer's own records`, `refuses to cancel someone else's appointment`, `ignores a link with a broken signature`.
5. **İade edilmiş ya da süresi dolmuş indirme linki:** Süresi dolmuş link 403 almalı. İade edilmiş siparişin linki 410 almalı. Sipariş id'si değiştirilmiş link 403 almalı. Testler Task 5'te: `refuses expired, tampered and refunded download links`.

---

## Dosya yapısı

```
app/
  Customers/
    Otp/OtpSender.php               # interface
    Otp/LogOtpSender.php
    Otp/ArrayOtpSender.php
    PhoneVerification.php           # gönder, doğrula, hatırla
    OtpThrottled.php                # exception: retryAfterSeconds
  Livewire/Concerns/VerifiesPhone.php # BookingSheet + MyBookings ortak OTP adımı
  Livewire/MyBookings.php           # "Randevularım"
  Booking/{CancelAppointment,RescheduleAppointment,CancelOutcome,CancellationNotAllowed}.php
  Payments/Checkout/FulfilPurchase.php
  Http/Controllers/DigitalDownloadController.php
  Mail/DigitalDelivery.php
  Models/CustomerPackage.php
resources/views/livewire/my-bookings.blade.php
resources/views/mail/digital-delivery.blade.php
lang/tr/{otp,my_bookings}.php
```

---

### Task 1: Telefon doğrulama (OTP) altyapısı

**Files:**
- Create: `app/Customers/Otp/{OtpSender,LogOtpSender,ArrayOtpSender}.php`, `app/Customers/{PhoneVerification,OtpThrottled}.php`, `lang/tr/otp.php`
- Modify: `config/bukla.php`, `app/Providers/AppServiceProvider.php` (sürücü bağlama), `.env.example`, `phpunit.xml`
- Test: `tests/Feature/PhoneVerificationTest.php`

**Interfaces:**
- Produces:
  - `interface OtpSender { public function send(string $phone, string $code): void; }`. `$phone` E.164 biçimindedir.
  - `ArrayOtpSender`: `public array $sent` (`[['phone' => …, 'code' => …], …]`) ve `lastCodeFor(string $phone): ?string`. Testler kodu buradan okur.
  - `LogOtpSender`: `Log::info('otp', ['phone' => …, 'code' => …])` yazar (yalnızca yerelde).
  - Bağlama `config('bukla.otp.driver')` değerine göre `singleton` ile yapılır. Faz 3'teki ödeme sürücüsü gibi hatada kapalı kalır: `log` ve `array` üretimde `InvalidArgumentException` atar, bilinmeyen sürücü her ortamda atar.
  - `PhoneVerification`:
    - `send(string $phone, string $ip): void`. Sınır aşılırsa `OtpThrottled` atar (`public int $retryAfterSeconds`). Kodu `random_int` ile üretir. Önbellekte `otp:{phone}` anahtarıyla `['hash' => hash_hmac('sha256', $code, config('app.key')), 'attempts' => 0]` saklar, süresi `ttl_minutes`'tır. Yeni kod eskisinin yerine geçer.
    - `verify(string $phone, string $code): bool`. Karşılaştırma `hash_equals` ile yapılır. Yanlış denemede `attempts` artar; `max_attempts`'a ulaşınca kayıt silinir. Doğruysa kayıt silinir ve `remember($phone)` çağrılır.
    - `isVerified(string $phone): bool`. Bu istekte doğrulandıysa ya da çerezde süresi dolmamış kayıt varsa `true` döner.
    - Çerez `bukla_phones`: `{phone: expiresAtUnix}` JSON'u. En çok 5 numara tutar, en eski düşer. `Cookie::queue` ile süresi `remember_days` olarak yazılır. Laravel çerez şifrelemesi bu çerezi kapsar (`EncryptCookies` istisnası yok).

- [x] **Step 1: Write the failing tests** (`tests/Feature/PhoneVerificationTest.php`)
  - `it('sends a six digit code through the bound sender')`: `ArrayOtpSender` bir kayıt tutar, kod `/^\d{6}$/` biçimindedir. Önbellekteki değer kodun kendisini içermez.
  - `it('verifies the right code once')`: doğru kod `true` döner, aynı kod ikinci kez `false` döner
  - `it('expires the code after five minutes')`: `travel(6)->minutes()` → `false`
  - `it('burns the code after five wrong attempts')`: 5 yanlış denemeden sonra doğru kod da `false` döner
  - `it('throttles sending per phone and per ip')`: aynı numaraya 4. gönderim `OtpThrottled` atar. Aynı IP'den 10 farklı numaradan sonraki gönderim de atar.
  - `it('remembers a verified phone on this device for 30 days')`: doğrulama sonrası yanıtta `bukla_phones` çerezi var. Çerezle gelen sonraki istekte `isVerified` `true` döner. 31 gün sonra `false` döner.
  - `it('refuses test drivers in production')`: `app()->detectEnvironment(fn () => 'production')` ve `log` sürücüsüyle çözümleme atar
- [x] **Step 2:** Run: `php artisan test tests/Feature/PhoneVerificationTest.php` → Expected: FAIL (sınıflar yok)
- [x] **Step 3: Implement** — Yukarıdaki arayüzler, `config/bukla.php` içindeki `otp` bloğu ve `lang/tr/otp.php` (`sent`, `wrong`, `expired`, `throttled` (`:seconds`), `resend`, `code_label`)
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: müşteri telefon doğrulaması (OTP arayüzü, log/array sürücüleri, cihazda hatırlama)"`

---

### Task 2: Randevu penceresinde telefon doğrulaması

**Files:**
- Create: `app/Livewire/Concerns/VerifiesPhone.php`, `resources/views/livewire/partials/verify-phone.blade.php`
- Modify: `app/Livewire/BookingSheet.php`, `resources/views/livewire/booking-sheet.blade.php`, `app/Booking/BookAppointment.php` (müşteri güncelleme kuralı), `app/Models/Customer.php`, `lang/tr/booking.php`, `tests/Feature/{BookingSheetTest,PaidBookingSheetTest}.php` (akışa doğrulama adımı eklenir)
- Test: `tests/Feature/BookingSheetVerifyTest.php`

**Interfaces:**
- Consumes: `PhoneVerification` (Task 1)
- Produces:
  - Trait `VerifiesPhone`. Kullanan bileşende `public string $phone` ve `public string $code` olmalı.
    - `sendCode(PhoneVerification $v): void`: `OtpThrottled` gelirse `$error` alanına `otp.throttled` yazar.
    - `confirmCode(PhoneVerification $v): bool`: yanlış kodda `$error = otp.wrong` yazar.
    - `phoneVerified(): bool`: `PhoneVerification::isVerified(PhoneNumber::normalize($this->phone))`
    - Her eylem (`book`, `pay`, Randevularım eylemleri) işe başlamadan `phoneVerified()` kontrolü yapar. Adım atlatılarak doğrulama aşılamaz.
  - `Customer::remember(CustomerData $data, bool $verified): Customer`. Bu metot `BookAppointment` içindeki `firstOrCreate` ve "yalnızca boşsa doldur" mantığını taşır. `$verified=true` iken boş olmayan e-posta güncellenir. `BookAppointment` bu metodu `verified: true` ile çağırır, çünkü herkese açık akışta her yol doğrulamadan geçer. Paneldeki elle giriş `false` geçer.
  - `CustomerData` yeni alan alır: `?string $email = null` (mevcut çağrılar değişmez).
  - Pencerenin adımları:
    - Ödemesiz: `pick → details → verify → done`
    - Ödemeli: `pick → details → verify → consent → pay`
    - Numara bu cihazda hatırlanıyorsa `verify` adımı atlanır.
  - `details` adımına isteğe bağlı e-posta alanı eklenir (`booking.fields.email`, `email:rfc`, en çok 120 karakter).
  - `verify` adımında şunlar görünür: "Kodu +90 5xx xxx xx 12 numarasına gönderdik" (son 2 hane açık), 6 haneli kod alanı (`inputmode="numeric"`, `autocomplete="one-time-code"`), "Kodu yeniden gönder" (60 sn bekleme) ve "Numarayı değiştir".

- [x] **Step 1: Write the failing tests** (`tests/Feature/BookingSheetVerifyTest.php`)
  - `it('asks for the code before booking an unpaid service')`: `book` → adım `verify`, randevu yok, `ArrayOtpSender`'da bir kod var. Doğru kod → `done`, randevu `confirmed`.
  - `it('does not book with a wrong code')`
  - `it('skips the code on a remembered device')`: `bukla_phones` çerezi verilerek `book` → doğrudan `done`
  - `it('cannot skip verification by calling the final action directly')`: doğrulamadan `call('pay')` → randevu ve sipariş oluşmaz
  - `it('verifies before the consent step for paid services')`
  - `it('updates the email of a verified returning customer but keeps the name')`
  - `it('shows the throttle message instead of sending a fourth code')`
  - Mevcut `BookingSheetTest` ve `PaidBookingSheetTest`, doğrulama adımını yapacak biçimde güncellenir ve yeşil kalır
- [x] **Step 2:** Run: `php artisan test tests/Feature/BookingSheetVerifyTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: randevu penceresinde telefon doğrulaması"`

---

### Task 3: Randevusuz satın alma ve seans paketi teklifi

**Files:**
- Create: migration `2026_11_24_000001_create_customer_flow_tables.php`, `app/Models/CustomerPackage.php` (+ factory), `app/Payments/Checkout/FulfilPurchase.php`
- Modify:
  - Teklif: `app/Models/Offer.php`, `app/Filament/Esnaf/Resources/Offers/Schemas/OfferForm.php` (+ tablo: tür sütunu), `lang/tr/offers.php`
  - Ödeme: `app/Payments/Checkout/{StartCheckout,CompleteCheckout,ConsentDocuments}.php`, `app/Payments/ApproveDuePayouts.php`
  - Sayfa ve pencere: `app/Livewire/BookingSheet.php` (+ görünüm), `resources/views/public/partials/store.blade.php`, `app/Http/Controllers/PublicPageController.php`
- Test: `tests/Feature/PackagePurchaseTest.php`

**Interfaces:**
- Consumes: Faz 3 `StartCheckout`, `CompleteCheckout`, `CommissionSplit`. Task 2'deki `VerifiesPhone` ve `Customer::remember`.
- Produces:
  - Migration (bu fazın bütün şeması tek dosyada; Task 5 ve 6 bunu kullanır):
    - `offers` tablosuna yeni sütunlar: `session_count` (smallint, null), `validity_days` (smallint, null), `file_path` (null), `file_name` (null). CHECK `offers_type_fields`:
      - `service` → `duration_minutes` dolu
      - `package` → `session_count` 1–100 arası, `validity_days` 1–730 arası, `payment_mode='full'`
      - `digital` → `file_path` ve `file_name` dolu, `payment_mode='full'`
    - `package_services` tablosu (`tenant_id`, `package_id`, `service_id`). İki bileşik FK de `offers`'a gider. `unique(tenant_id, package_id, service_id)`.
    - `customer_packages` tablosu: `customer_id`, `offer_id`, `order_id` (unique, bileşik FK), `sessions_total`, `sessions_used` (varsayılan 0), `expires_at` (timestamptz). CHECK `0 <= sessions_used <= sessions_total`.
    - `appointments` tablosuna yeni sütunlar: `customer_package_id` (null, bileşik FK), `reschedule_count` (smallint, varsayılan 0)
    - `tenants` tablosuna yeni sütunlar: `cancel_notice_hours` (smallint, varsayılan 24), `reschedule_max` (smallint, varsayılan 1)
    - Yeni iki kiracı tablosu `Rls::enable` ile açılır.
  - `Offer::packageServices(): BelongsToMany`, `Offer::isPurchasable(): bool` (`package|digital`, aktif, özellik açık, `tenant->canAcceptPayments()`), `Offer::validityEndsFrom(CarbonImmutable $paidAt): CarbonImmutable`
  - `CustomerPackage::remaining(): int`, `scopeUsableFor(Builder $q, Offer $service, CarbonImmutable $now)` (kalan > 0, süresi geçmemiş, hizmeti kapsıyor), `customer(): BelongsTo`, `offer(): BelongsTo`
  - `StartCheckout::forPurchase(Offer $offer, Customer $customer, string $consentText, string $ip): array{order: Order, session: CheckoutSession}`. Mevcut `handle(Appointment …)` ile ortak tek bir özel metot kullanır. `appointment_id` boştur, `total_minor` ile `amount_minor` aynıdır, rezerv tutulmaz.
  - `CompleteCheckout`:
    - Randevusu olmayan siparişte ödeme yoksa yalnızca sipariş `failed` olur; `holds->release` çağrılmaz.
    - Ödeme varsa `confirmAppointment` yerine `FulfilPurchase::handle(Order $order): void` çağrılır.
    - `refundUnwanted` randevu boşken de çalışır.
  - `FulfilPurchase::handle`:
    - Teklif paketse `CustomerPackage::firstOrCreate(['order_id' => …], …)` çalışır. `expires_at = paid_at + validity_days` olur. Tekrar çağrılsa da tek satır kalır.
    - Teklif dijitalse Task 5'te dolar. Bu görevde boş bir dal olarak kalır.
  - `ConsentDocuments::render(Tenant $t, Offer $o, ?CarbonImmutable $startsAt, Money $amount): string`. `startsAt` boşsa randevu satırı yazılmaz. Paket metninde "N seans, satın alımdan itibaren M gün geçerli" ifadesi yer alır.
  - `ApproveDuePayouts`: randevusu olmayan siparişler `paid_at + approve_after_hours` geçince onaylanır. Randevulu siparişin kuralı değişmez.
  - Teklif formu:
    - En üstte `type` seçimi bulunur: `service|package|digital`. Kayıttan sonra kilitlenir.
    - Paket ve dijital, ödeme alma kapalıyken ya da özellik paket dışındayken devre dışıdır ve yardım metni gösterilir.
    - Paket seçilince şu alanlar görünür: seans sayısı, geçerlilik (gün), kapsanan hizmetler (en az bir aktif `service`). Süre, tampon, yer ve personel alanları gizlenir. `payment_mode` `full` olarak sabitlenir.
  - Mağaza kartında `type` teklif türünden gelir (`service` → `appointment`). Paket kartının meta satırı "5 seans · 90 gün" olur. Satın alınamayan paket ve dijital teklifler mağazada gösterilmez.
  - Pencere: `openFor` paket ya da dijital teklif için `details` adımından başlar. Akış `details → verify → consent → pay` olur. Dönüşte "tamam" ekranında "Paketin hazır: 5 seans, 21 Şubat'a kadar" yazar.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/PackagePurchaseTest.php`, FakeGateway)
  - `it('requires session count, validity and covered services for a package')`: form doğrulaması ve CHECK kısıtı (`package` ama `session_count` boş → `QueryException`)
  - `it('offers packages only to tenants who can take payments')`
  - `it('sells a package without an appointment and opens a balance')`: details → verify → consent → pay → `settle` → dönüş. Sonuçta sipariş `paid`, `appointment_id` boş, bir `customer_packages` satırı var (`sessions_total=5`, `expires_at = paid_at + 90 gün`).
  - `it('opens the balance only once')`: dönüş + webhook + uzlaştırma → tek satır
  - `it('marks a declined package payment failed without touching appointments')`
  - `it('approves a purchase payout a day after payment')`: 23 saatte onaylanmaz, 25 saatte onaylanır
  - `it('shows packages on the store with the buy button')`: `bukla.offer.cta.package` metni ve "5 seans" görünür
- [ ] **Step 2:** Run: `php artisan test tests/Feature/PackagePurchaseTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS (`RlsCoverageTest` dahil)
- [ ] **Step 5: Commit** — `git commit -m "feat: seans paketi satışı ve randevusuz satın alma akışı"`

---

### Task 4: Paketten seans kullanma

**Files:**
- Modify: `app/Booking/BookAppointment.php`, `app/Livewire/BookingSheet.php` (+ görünüm), `lang/tr/booking.php`, `app/Filament/Esnaf/Resources/Appointments/Tables/AppointmentsTable.php` (Ödeme sütunu: "Paketten · 3/5")
- Test: `tests/Feature/PackageUseTest.php`

**Interfaces:**
- Consumes: Task 3'teki `CustomerPackage::scopeUsableFor`
- Produces:
  - `BookAppointment::handle(...)` yeni bir son parametre alır: `?CustomerPackage $package = null`. Paket verilirse aynı işlem içinde şunlar olur:
    - Paket satırı `lockForUpdate` ile kilitlenir ve `usableFor(offer, now)` koşulu yeniden denetlenir. Koşul tutmazsa `SlotNotOffered(SlotNotOffered::PACKAGE)` atılır (yeni sabit).
    - Paket müşterisi ile randevu müşterisi aynı olmalıdır, değilse yine `PACKAGE` atılır.
    - `sessions_used` bir artar.
    - Randevu `confirmed` olur, `customer_package_id` dolar, `collectPayment` yok sayılır (ödeme yok, rezerv yok).
  - Pencere: doğrulamadan sonra müşterinin bu hizmeti kapsayan kullanılabilir paketi varsa yeni bir `use_package` adımı görünür. İki seçenek sunulur: "Paketinden kullan (3 seans kaldı)" ya da hizmet ödemeliyse "Normal öde". Birden fazla paket varsa süresi en yakın biten seçilir.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/PackageUseTest.php`)
  - `it('books a paid service from the package without payment')`: `sessions_used` 1 olur, sipariş oluşmaz, randevu `confirmed`
  - `it('offers the package only for covered services and before it expires')`
  - `it('never spends more sessions than the package has')`: `sessions_used = sessions_total - 1` olan paketle iki ardışık `handle` çağrılır (ikincisi farklı saatte). İkincisi `SlotNotOffered::PACKAGE` atar. Ayrıca doğrudan `update(['sessions_used' => total + 1])` `QueryException` atar (CHECK).
  - `it('refuses another customer\'s package')`
  - `it('shows the package use in the appointments table')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/PackageUseTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: randevuda paketten seans kullanma"`

---

### Task 5: Dijital dosya satışı ve süreli indirme linki

**Files:**
- Create: `app/Http/Controllers/DigitalDownloadController.php`, `app/Mail/DigitalDelivery.php`, `resources/views/mail/digital-delivery.blade.php`
- Modify: `app/Payments/Checkout/FulfilPurchase.php`, `app/Payments/Checkout/OrderLocator.php` (`byId`), `app/Filament/Esnaf/Resources/Offers/Schemas/OfferForm.php`, `app/Models/Offer.php`, `app/Models/Order.php` (`downloadUrl()`), `app/Livewire/BookingSheet.php` (+ görünüm), `routes/web.php`, `config/bukla.php`, `lang/tr/{offers,booking}.php`
- Test: `tests/Feature/DigitalProductTest.php`

**Interfaces:**
- Consumes: Task 3'teki satın alma akışı
- Produces:
  - Teklif formunda `digital` seçilince dosya yükleme alanı görünür:
    - Disk `config('bukla.digital_disk')`, klasör `digital/{tenant_id}`, görünürlük `private`
    - En büyük boyut `digital_max_kb`
    - Kabul edilen türler: `application/pdf`, `application/epub+zip`, `application/zip`, `audio/mpeg`, `audio/mp4`, `image/png`, `image/jpeg`
    - Özgün ad `file_name` alanına yazılır (`storeFileNamesIn`)
  - `OrderLocator::byId(string $orderId): ?array{0: Tenant, 1: string}`. `byToken` ile aynı dar bypass düzeni kullanılır. ULID değilse `null` döner.
  - `Order::downloadUrl(): string` = `URL::temporarySignedRoute('digital.download', now()->addHours(config('bukla.download_link_hours')), ['order' => $this->id])`
  - Rota: `GET /indir/{order}` (`digital.download`), `signed` ve `throttle:30,1` ara katmanlarıyla. Denetleyici şöyle çalışır:
    - `byId` ile kiracı bulunur, iş `CurrentTenant::run` içinde yürür.
    - Sipariş `paid` ya da `partially_refunded` değilse 410 döner.
    - Teklif `digital` değilse 404 döner.
    - Dosya `Storage::disk(...)->download($offer->file_path, $offer->file_name)` ile verilir.
    - Esnaf dosyayı sonradan değiştirdiyse müşteri güncel dosyayı alır.
  - `FulfilPurchase`, dijital siparişte müşterinin e-postası varsa `Mail::to(...)->queue(new DigitalDelivery($order))` çalıştırır. Gönderim işlem tamamlandıktan sonra yapılır (`afterCommit`). E-postada ürün adı, esnaf adı, indirme linki, linkin 72 saat geçerli olduğu ve "Randevularım"dan yeni link alınabileceği yazar.
  - Pencerenin "tamam" ekranında "Dosyanı indir" düğmesi bulunur (`downloadUrl()`).
  - Onay metni: dijital içerikte cayma hakkının istisna olduğu belirtilir (Mesafeli Sözleşmeler Yönetmeliği m.15/ğ, TASLAK) ve onay kutusunun metni "Dosyanın hemen teslim edilmesini ve cayma hakkımın kalkmasını onaylıyorum" olur.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/DigitalProductTest.php`, `Storage::fake`, `Mail::fake`)
  - `it('stores the uploaded file on the private disk with its original name')`
  - `it('delivers a download link after payment')`: "tamam" ekranında link görünür. E-posta verildiyse `DigitalDelivery` kuyruğa girer, verilmediyse girmez.
  - `it('downloads the file through a signed link')`: 200 yanıtı ve `Content-Disposition` başlığında özgün ad
  - `it('refuses expired, tampered and refunded download links')`: 73 saat sonra 403; id'si değiştirilmiş link 403; `RefundOrder` sonrası 410
  - `it('never serves a file from another tenant')`: başka kiracının siparişiyle imzalanmış link yalnızca o siparişin dosyasını verir. İmza id'yi kapsar.
  - `it('states the waiver of withdrawal for digital content')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/DigitalProductTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: dijital dosya satışı ve süreli indirme linki"`

---

### Task 6: İptal ve erteleme kuralları

**Files:**
- Create: `app/Booking/{CancelAppointment,RescheduleAppointment,CancelOutcome,CancellationNotAllowed}.php`
- Modify: `app/Filament/Esnaf/Resources/Appointments/Tables/AppointmentsTable.php` (iptal eylemi `CancelAppointment`'a geçer), `app/Filament/Esnaf/Pages/EditPage.php` (iki yeni ayar), `app/Models/{Tenant,Appointment}.php`, `lang/tr/{page,appointments}.php`
- Test: `tests/Feature/CancelRescheduleTest.php`

**Interfaces:**
- Consumes: Faz 3 `RefundOrder`, Task 3'teki `customer_packages`, `appointments.reschedule_count`, kiracı ayarları
- Produces:
  - `final readonly class CancelOutcome(?Money $refunded, bool $sessionReturned, bool $late)`
  - `CancellationNotAllowed extends RuntimeException` (`public string $reason`: `status|started|reschedule_limit|too_late`)
  - `CancelAppointment::handle(Appointment $a, string $by, string $ip = '127.0.0.1', ?CarbonImmutable $now = null): CancelOutcome`. `$by` şunlardan biridir: `tenant|customer`.
    - Tek işlem içinde kilit sırası: önce sipariş (varsa), sonra randevu, sonra paket. Bu sıra Faz 3 I4 düzeltmesindeki sırayla aynıdır.
    - Kilitten sonra randevu `confirmed` değilse ya da başlamışsa `CancellationNotAllowed` atılır. Böylece çift tıklama 500 vermez; panel bunu bildirime çevirir.
    - `late = $by === 'customer' && now > starts_at - cancel_notice_hours`. Esnaf iptalinde `late` her zaman `false`'tur.
    - `late` değilse ödenmiş siparişte kalan tutar `RefundOrder` ile iade edilir ve paket seansı geri verilir (`sessions_used - 1`).
    - `late` ise iade yapılmaz ve seans geri verilmez.
    - `RefundOrder` hata verirse işlem geri alınır, randevu değişmez ve `PaymentProviderError` yukarı atılır.
    - Randevu `cancelled` olur ve `cancellation_reason = $by` yazılır.
  - `RescheduleAppointment::handle(Appointment $a, CarbonImmutable $newStartUtc, ?CarbonImmutable $now = null): Appointment`. Yalnızca müşteri kullanır.
    - Randevu kilitlenir. Şu durumlarda `CancellationNotAllowed` atılır:
      - durum `confirmed` değilse (`status`)
      - iptal süresi geçmişse (`too_late`)
      - `reschedule_count >= reschedule_max` ise (`reschedule_limit`)
    - Personel aynı kalır. Yeni saat `AvailabilityService::isOffered(offer, newStart, staff, now)` ile denetlenir, sunulmuyorsa `SlotNotOffered(TIME)` atılır.
    - `starts_at`, `ends_at` ve `blocked_until` güncellenir, `reschedule_count` bir artar. Çakışma kısıtı hata verirse `SlotTaken` atılır.
    - Sipariş ve paket değişmez.
  - `Appointment::cancellationDeadline(): CarbonImmutable` = `starts_at - tenant.cancel_notice_hours`
  - Sayfam → Randevu ayarlarına iki alan eklenir: "Ücretsiz iptal süresi (saat)" ve "En fazla erteleme". Yardım metinleri şöyledir: "Bu süreden sonra iptal eden müşteriye ödemesi iade edilmez, paket seansı geri yüklenmez." ve "0 yazarsan müşteri erteleyemez."

- [ ] **Step 1: Write the failing tests** (`tests/Feature/CancelRescheduleTest.php`, FakeGateway, `cancel_notice_hours=24`)
  - `it('refunds fully and returns the session when cancelled in time')`: 48 saat kala müşteri iptali yapılır. ₺150 kaporalı randevuda `refunded=15000` olur. Paketli randevuda `sessions_used` 1 azalır.
  - `it('cancels late without a refund')`: 3 saat kala müşteri iptali yapılır. Randevu `cancelled/customer` olur, `refunds` boş kalır, `late=true` döner, seans geri gelmez.
  - `it('always refunds when the tenant cancels')`: 3 saat kala esnaf iptali tam iade yapar
  - `it('keeps the appointment when the refund fails')`: `failNext('refundItem')` → randevu `confirmed`, `sessions_used` değişmez
  - `it('does not fail on a second cancel click')`: ikinci çağrı `CancellationNotAllowed('status')` atar. Panelde bu bir bildirimdir, 500 değildir (Faz 3 M2).
  - `it('moves the appointment and counts it')`, `it('refuses a reschedule past the limit or the deadline')`, `it('refuses a reschedule onto a taken time')`
  - `it('saves the cancellation rules from the page settings')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/CancelRescheduleTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS (`RefundOrderTest`'teki panel iptal testleri dahil)
- [ ] **Step 5: Commit** — `git commit -m "feat: esnafın iptal/erteleme kuralları, ortak iptal eylemi (M2 kapandı)"`

---

### Task 7: "Randevularım" sayfası

**Files:**
- Create: `app/Livewire/MyBookings.php`, `resources/views/livewire/my-bookings.blade.php`, `lang/tr/my_bookings.php`
- Modify: `routes/web.php` (iki rota grubuna da eklenir), `app/Models/Customer.php` (`myBookingsUrl(Tenant $t): string`), `app/Livewire/BookingSheet.php` ("tamam" ekranında link), `resources/views/public/partials/bio.blade.php` (alt kısma küçük "Randevularım" linki)
- Test: `tests/Feature/MyBookingsTest.php`

**Interfaces:**
- Consumes: `VerifiesPhone` (Task 2), `CancelAppointment` / `RescheduleAppointment` (Task 6), `CustomerPackage` (Task 3), `Order::downloadUrl()` (Task 5)
- Produces:
  - Rotalar: `GET /{slug}/randevularim` (`public.my`) ve alt alan adında `GET /randevularim` (`public.sub.my`). Ara katman `ResolvePublicTenant`'tır. Sayfa tam sayfa Livewire bileşenidir ve herkese açık sayfanın düzenini (tema rengi dahil) kullanır.
  - `Customer::myBookingsUrl(Tenant $t)` = `URL::signedRoute('public.my', ['slug' => $t->slug, 'c' => $this->id])`. Süresiz imzalıdır, çünkü içerik yine telefon doğrulaması ister.
  - `MyBookings` bileşeni:
    - `#[Locked] tenantId`. Kiracı bağlamı `BookingSheet::boot` ile aynı şekilde kurulur.
    - Geçerli imzalı `c` varsa ve müşteri bu kiracıya aitse telefon önceden dolar ve maskelenir. İmza bozuksa `c` yok sayılır.
    - Akış: numara gir → kod → liste. Numara hatırlanıyorsa liste hemen açılır.
    - "Kod gönderildi" yanıtı, numara müşteri olsun ya da olmasın aynıdır. Kayıtsız numara doğrulanınca boş liste görür.
    - Liste bölümleri:
      - **Gelecek randevular:** hizmet, tarih ve saat, personel, ödeme durumu. Altında kural satırı: "21 Kasım 14.30'a kadar ücretsiz iptal". "İptal et" ve "Ertele" düğmeleri bulunur. Ertele düğmesi, hak kalmamışsa ya da iptal süresi geçmişse gizlenir.
      - **Paketlerim:** ad, "3/5 seans kaldı", son kullanma tarihi.
      - **Dosyalarım:** ad ve taze `downloadUrl()`.
      - **Geçmiş:** son 10 randevu, salt okunur.
    - Eylemler (`cancel(int $appointmentId)`, `reschedule(int $appointmentId, string $date, string $time)`): önce `phoneVerified()` denetlenir, sonra randevu yalnızca doğrulanmış telefonun müşterisine ait randevular arasında aranır. Bulunamazsa 404 döner.
    - İptal onay penceresi sonucu önceden söyler: "₺150 iade edilir", "İptal süresi geçti. Ödemen iade edilmez." ya da "Seansın paketine geri yüklenir."
    - Erteleme, randevu penceresindeki tarih ve saat seçicisini aynı personel için kullanır. `AvailabilityService` sınıfı `BookingSheet` ile aynı şekilde çağrılır.
    - `PaymentProviderError` gelirse "İade şu an yapılamadı, randevun iptal edilmedi. Biraz sonra yeniden dene." mesajı gösterilir.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/MyBookingsTest.php`)
  - `it('opens with a code and lists upcoming appointments, packages and files')`
  - `it('prefills the phone from a signed link and asks only for the code')`
  - `it('opens straight away on a remembered device')`
  - `it('ignores a link with a broken signature')`: `c` değiştirilmiş link telefonu doldurmaz ve hiçbir randevu göstermez
  - `it('answers the same for unknown phones')`: kayıtlı ve kayıtsız numara için aynı ekran ve aynı mesaj gösterilir, ikisinde de bir kod gönderilir
  - `it('shows only the verified customer\'s own records')`: aynı kiracıdaki başka müşterinin ve başka kiracıdaki aynı numaranın kayıtları görünmez
  - `it('refuses to cancel someone else\'s appointment')`: başka müşterinin randevu id'siyle `call('cancel', id)` → 404, randevu değişmez
  - `it('cancels in time with a refund and late without one')`
  - `it('reschedules within the limit')`
  - `it('links to my bookings from the done screen')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/MyBookingsTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: Randevularım sayfası (imzalı link + telefon doğrulaması, iptal, erteleme, paketler, dosyalar)"`

---

### Task 8: Faz kapısı

**Files:**
- Modify: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md` (devredilenler)

- [ ] **Step 1: Tarayıcı denemesi** (`php artisan serve` + Playwright, `OTP_DRIVER=log`, `PAYMENT_DRIVER=fake`). Kod `storage/logs/laravel.log`'dan okunur. Denenecek akışlar:
  1. Ödemesiz randevu: kod istenir → tamam → Randevularım linki
  2. Paket satın alma → aynı numarayla paketten randevu
  3. Dijital dosya satın alma → indirme
  4. Randevularım: geç ve zamanında iptal, erteleme
  5. Telefon genişliğinde (390 px) görünüm
- [ ] **Step 2:** Run: `php artisan test` → Expected: tüm testler PASS. Run: `vendor/bin/pint --test` → Expected: temiz.
- [ ] **Step 3:** Bütün dal tek bir inceleyiciyle incelenir (`superpowers:requesting-code-review`). Bulgular düzeltilir, ertelenen küçükler ledger'a yazılır.
- [ ] **Step 4:** Kutular `[x]` yapılır. `git tag faz-04-tamam`, `PROGRESS.md` güncellenir (Faz 4 tamamlandı, Faz 5 onay bekliyor).
- [ ] **Step 5: Commit** — `git commit -m "docs: faz 4 tamamlandı"`. Ardından **DUR**: kullanıcıya özet verilir ve "devam" beklenir.
