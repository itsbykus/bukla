# Faz 2: Esnaf Sayfası ve Randevu Motoru Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Esnafın personelini, çalışma saatlerini ve hizmetlerini tanımlayabildiği, müşterinin esnafın Bio/Mağaza sayfasından ödemesiz randevu alabildiği ve çift randevunun veritabanı seviyesinde engellendiği sistemi kurmak.

**Architecture:** Kiracıya ait yeni tablolar (personel, çalışma saatleri, izinler, teklifler, müşteriler, randevular, sayfa profili) Faz 1'deki `BelongsToTenant` + `Rls::enable` düzenini kullanır. Çakışma kontrolü iki katmanlıdır: uygulamadaki müsaitlik hesabı ve PostgreSQL `EXCLUDE USING gist` kısıtı. Herkese açık sayfa Blade ile sunucuda oluşur. Bio/Mağaza geçişi Alpine ile anlık yapılır ve adres `history.pushState` ile güncellenir. Randevu penceresi bir Livewire bileşenidir. Esnaf tarafındaki yönetim ekranları Filament kaynaklarıdır.

**Tech Stack:** Laravel 13, PostgreSQL 17 (+ btree_gist), Filament 5, Livewire 4 + Alpine, Tailwind 4 + Vite, Pest 4.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§5, §6, §7 adım 1–2 ve 5–6'nın ödemesiz kısmı, §8)

**Yol haritası:** `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`. Çalışma kuralları ve "Faz 1 incelemesinden devredilenler" bölümü oradadır.

## Global Constraints

- Faz 1'deki tüm kısıtlar geçerli: yalnızca yerel git, `.env` gizli, `platform` rolü superuser değil, para kuruş cinsinden ve `int`, oranlar bps, zamanlar UTC, arayüz metinleri `lang/tr`.
- **Kiracıya ait her yeni tablo:** `tenant_id` char(26) olur, `tenants.id`'ye FK verilir, `Rls::enable('<tablo>')` çağrılır ve modeli `BelongsToTenant` kullanır. Pivot tablolar da bu kurala dahildir.
- **Randevu zamanları:** `timestamptz` olarak UTC saklanır, kiracının `timezone` alanında gösterilir. Gün ve saat hesabı her zaman kiracının saat diliminde yapılır.
- **Çakışma kuralı:** Aynı personelin iptal edilmemiş iki randevusunun `[starts_at, blocked_until)` aralıkları çakışamaz. `blocked_until = ends_at + buffer`.
- **Varsayılan randevu ayarları** (kiracı seviyesinde, panelden değiştirilebilir):
  - En kısa önceden alma süresi: `booking_min_notice_minutes = 60`
  - En uzak alma süresi: `booking_max_advance_days = 60`
  - Saat aralığı adımı: `booking_slot_step_minutes = 15`
- Faz 2'de ödeme yok. Hizmetin `payment_mode` alanı `full | deposit | unpaid` değerlerini alabilir, ama panel formu yalnızca `unpaid` sunar ve herkese açık akış yalnızca `unpaid` randevu oluşturur. Ödemeli modlar Faz 3'te açılır.
- Faz 2'de OTP yok (Faz 4). Müşteri ad ve telefon girer, telefon E.164 biçimine çevrilip saklanır.
- **Adresler:**
  - Birincil adres: `{APP_URL}/{slug}` ve `{APP_URL}/{slug}/magaza`.
  - Aynı sayfalar `{slug}.{PLATFORM_ROOT_DOMAIN}` ve `{slug}.{PLATFORM_ROOT_DOMAIN}/magaza` adreslerinden de sunulur.
  - Slug büyük harfle gelirse 301 ile küçük harfe yönlendirilir.
- **Sayfa davranışı:** Varsayılan görünüm her zaman Bio'dur. Sepet yoktur. Mağazada aktif teklif yoksa Bio/Mağaza düğmesi gizlenir. Düğme etiketi `Mağaza · N` biçimindedir.
- **Yeni dış bağımlılık yok.** Telefon normalleştirme kendi küçük sınıfımızla yapılır.

## Review Focus

1. **Saat dilimi ve gün sınırı:** Europe/Istanbul'da gece yarısına yakın saatler ve yaz saati değişen bir bölgede (Europe/Berlin, 2027-03-28) yaz saati günü. Saatler doğru hesaplanmalı, çift ya da eksik saat çıkmamalı, hata oluşmamalı. Testler Task 3'te: `handles a DST change day`, `does not spill into the next day`.
2. **Aynı saate eşzamanlı iki rezervasyon:** Biri başarılı olmalı, diğeri "Bu saat az önce doldu" mesajını görmeli. 500 hatası olmamalı. Test Task 4'te: `turns an exclusion violation into SlotTaken`.
3. **Elle oluşturulmuş istekle geçersiz saat:** Geçmiş bir saat, en kısa önceden alma süresinin altındaki, en uzak alma süresinin ötesindeki ya da adıma uymayan bir saat reddedilmeli. Test Task 4'te: `rejects a start that is not an offered slot`.
4. **Ayrılmış rotalar ve slug'lar:** `/admin`, `/panel`, `/livewire` herkese açık sayfa tarafından ele geçirilmemeli. Askıdaki ya da bilinmeyen slug 404 vermeli. Büyük harfli slug küçük harfe yönlendirilmeli. Bio'daki `javascript:` linkleri çalışmamalı. Testler Task 8 ve Task 9'da.
5. **Sayfa açıkken değişen veri:** Sayfa açıldıktan sonra personel ya da hizmet pasif yapılırsa, randevu nazik bir hatayla reddedilmeli. Test Task 10'da: `rejects booking an offer deactivated after the sheet opened`.

---

## Dosya yapısı

```
app/
  Booking/
    AvailabilityService.php      # slots(): verilen gün için uygun başlangıç saatleri
    Slot.php                     # readonly: CarbonImmutable start (UTC), list<int> staffIds
    BookAppointment.php          # handle(): doğrula + müşteri bul/oluştur + randevu oluştur
    CustomerData.php             # readonly: name, phone (E.164), email?
    SlotTaken.php                # exception
    SlotNotOffered.php           # exception
    StaffAssigner.php            # "Farketmez" seçiminde personel seçimi
  Support/PhoneNumber.php        # normalize(string, country='TR'): ?string
  Enums/{OfferType,LocationMode,PaymentMode,AppointmentStatus}.php
  Models/{StaffMember,WorkingHour,TimeOff,Offer,Customer,Appointment,TenantProfile}.php
  Tenancy/TenantDefaults.php     # yeni kiracıya personel + çalışma saatleri + profil
  Tenancy/StaffLimit.php         # personel limiti kontrolü
  Http/Controllers/PublicPageController.php
  Http/Middleware/ResolvePublicTenant.php
  Livewire/BookingSheet.php
  Filament/Esnaf/Resources/{StaffMembers,Offers,Appointments,Customers}/...
  Filament/Esnaf/Pages/EditPage.php   # "Sayfam": bio, linkler, yorumlar, randevu ayarları
resources/views/public/{layout,page,partials/bio,partials/store,partials/offer-card}.blade.php
resources/views/livewire/booking-sheet.blade.php
resources/css/public.css
routes/web.php
database/migrations/...
tests/Unit/PhoneNumberTest.php
tests/Feature/{HardeningTest,RlsCoverageTest,BookingSchemaTest,AvailabilityTest,BookAppointmentTest,
  TenantDefaultsTest,StaffResourceTest,OfferResourceTest,AppointmentResourceTest,PublicPageTest,
  EditPageTest,BookingSheetTest}.php
```

---

### Task 1: Faz 1'den devredilen sağlamlaştırmalar ve RLS kapsam testi

**Files:**
- Create: migration `harden_users_and_tenants` (benzersiz `lower(email)` indeksi; `tenants.plan_code` → `plans.code` FK, `on update cascade`, `restrict on delete`), `tests/Feature/HardeningTest.php`, `tests/Feature/RlsCoverageTest.php`
- Modify:
  - `app/Models/User.php`: email mutator ile küçük harf.
  - `app/Tenancy/Rls.php`: koşul `tenant_id = nullif(current_setting('app.tenant_id', true), '')`. Sütun cast edilmez, böylece indeks kullanılabilir.
  - `app/Filament/Esnaf/Pages/RegisterTenant.php`: unique ihlalinde form hatası.

**Interfaces:**
- Produces: `RlsCoverageTest`. Bu test, `tenant_id` sütunu olan **her** tablonun RLS ve FORCE RLS'inin açık olduğunu doğrular (izin listesi: `memberships`). Sonraki görevlerdeki her tablo buna tabidir.

- [x] **Step 1: Başarısız testleri yaz**

```php
// tests/Feature/RlsCoverageTest.php
it('enables forced RLS on every table that has a tenant_id column', function () {
    $tables = collect(DB::select("
        select c.relname as name, c.relrowsecurity as rls, c.relforcerowsecurity as force
        from pg_class c join pg_namespace n on n.oid = c.relnamespace
        join pg_attribute a on a.attrelid = c.oid and a.attname = 'tenant_id' and not a.attisdropped
        where n.nspname = 'public' and c.relkind = 'r'
    "))->reject(fn ($t) => in_array($t->name, ['memberships'], true));

    foreach ($tables as $t) {
        expect([$t->name, $t->rls, $t->force])->toBe([$t->name, true, true]);
    }
});
```

```php
// tests/Feature/HardeningTest.php
it('stores e-mails in lowercase', fn () =>
    expect(User::factory()->create(['email' => 'Ayse@Example.COM'])->email)->toBe('ayse@example.com'));

it('rejects a second account that differs only by e-mail case at the database level', function () {
    User::factory()->create(['email' => 'ayse@example.com']);
    expect(fn () => DB::transaction(fn () => DB::table('users')->insert([
        'name' => 'x', 'email' => 'AYSE@example.com', 'password' => 'x',
    ])))->toThrow(QueryException::class);
});

it('refuses a tenant with an unknown plan code', function () {
    expect(fn () => DB::transaction(fn () => Tenant::factory()->create(['plan_code' => 'yok'])))
        ->toThrow(QueryException::class);
});

it('reports a slug taken between validation and insert as a form error', function () {
    $this->seed(PlanSeeder::class);
    Filament::setCurrentPanel('esnaf');
    $this->actingAs(User::factory()->create());
    $page = livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir', 'profession' => 'berber', 'slug' => 'kadir']);
    Tenant::factory()->create(['slug' => 'kadir']);   // concurrent winner
    $page->call('register')->assertHasFormErrors(['slug']);
});
```

`RlsTest` ve `TenantScopeTest` mevcut halleriyle geçmeye devam etmelidir.

Tenant oluşturan testlerde artık FK geçerli olduğu için `PlanSeeder` gerekir. Bunu Pest.php'de global bir `beforeEach` ile `$this->seed(PlanSeeder::class)` çağırarak çöz. Feature testlerinde tekrarlanan seed çağrıları da bu sayede gereksiz hale gelir.

- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter='HardeningTest|RlsCoverageTest'` → FAIL (RLS kapsam testi geçer, çünkü henüz kiracı tablosu yok. Bu beklenen durum. Diğer dört test FAIL olur).
- [x] **Step 3: Kodu yaz.**
  - `Rls::enable` koşulu `tenant_id = nullif(current_setting('app.tenant_id', true), '')` olur. `char(26)` ile metin karşılaştırması indeks kullanır.
  - `RegisterTenant::handleRegistration` unique ihlali (`UniqueConstraintViolationException`) yakalar ve `ValidationException::withMessages(['data.slug' => ...])` fırlatır.
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → tüm testler PASS.
- [x] **Step 5: Commit.** `fix: e-posta küçük harf, plan FK, RLS indeks dostu koşul, slug yarışı; RLS kapsam testi`

---

### Task 2: Randevu veri modeli

**Files:**
- Create:
  - migration `create_booking_tables`
  - `app/Enums/{OfferType,LocationMode,PaymentMode,AppointmentStatus}.php`
  - `app/Models/{StaffMember,WorkingHour,TimeOff,Offer,Customer,Appointment,TenantProfile}.php` ve bunların factory'leri
- Modify: `app/Models/Tenant.php`: `staffMembers()`, `offers()`, `customers()`, `appointments()` hasMany ve `profile()` hasOne ilişkileri. Filament tenancy, kaynakları bu ilişki adlarıyla kapsamlar.
- Test: `tests/Feature/BookingSchemaTest.php`

**Interfaces:**
- Produces (tablolar; hepsi `tenant_id` + RLS):
  - **`staff_members`:** `id`, `tenant_id`, `user_id` (nullable FK users), `name`, `is_active` (bool, default true), `sort` (int)
  - **`working_hours`:** `id`, `tenant_id`, `staff_member_id` (FK cascade), `weekday` (smallint 1=Pzt … 7=Paz, ISO), `starts_at` (time), `ends_at` (time; check `ends_at > starts_at`)
  - **`time_offs`:** `id`, `tenant_id`, `staff_member_id`, `starts_at` (timestamptz), `ends_at` (timestamptz), `reason` (nullable)
  - **`offers`:**
    - Genel: `id`, `tenant_id`, `type` (OfferType, Faz 2'de sadece `service`), `name`, `description` (nullable), `category` (nullable), `image_path` (nullable), `is_active` (default true), `sort`
    - Fiyat: `price_minor` (int), `compare_at_price_minor` (nullable), `currency` (char 3)
    - Hizmete özel: `duration_minutes` (nullable int), `buffer_minutes` (int default 0), `location_mode` (LocationMode, nullable), `payment_mode` (PaymentMode default 'unpaid'), `deposit_minor` (nullable)
  - **`offer_staff_member`:** `tenant_id`, `offer_id`, `staff_member_id` (pk ikisi)
  - **`customers`:** `id`, `tenant_id`, `name`, `phone` (E.164), `email` (nullable), timestamps; unique(`tenant_id`, `phone`)
  - **`appointments`:**
    - Bağlantılar: `id`, `tenant_id`, `staff_member_id`, `offer_id`, `customer_id`
    - Zaman: `starts_at`, `ends_at`, `blocked_until` (timestamptz)
    - Diğer: `status` (AppointmentStatus), `location` (LocationMode), `price_minor`, `currency`, `notes` (nullable), timestamps
    - Kısıt:
      ```sql
      CREATE EXTENSION IF NOT EXISTS btree_gist;
      ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap
        EXCLUDE USING gist (staff_member_id WITH =, tstzrange(starts_at, blocked_until, '[)') WITH &&)
        WHERE (status <> 'cancelled');
      ```
  - **`tenant_profiles`:**
    - Temel: `tenant_id` (pk + FK), `headline`, `bio` (text), `avatar_path`, `cover_path`, `theme_color` (char 7, default '#3b4cca')
    - İletişim: `address`, `map_url`, `whatsapp_phone`
    - JSON alanlar: `socials` (json `{instagram,tiktok,youtube,facebook,website}`), `links` (json `[{label,url}]`), `testimonials` (json `[{author,text,rating}]`)
  - **`tenants` tablosuna eklenen sütunlar:** `booking_min_notice_minutes` (default 60), `booking_max_advance_days` (default 60), `booking_slot_step_minutes` (default 15)
- **Enum değerleri:**
  - `OfferType`: `service, package, membership, digital`
  - `LocationMode`: `in_person, online, both`
  - `PaymentMode`: `full, deposit, unpaid`
  - `AppointmentStatus`: `pending_payment, confirmed, completed, no_show, cancelled`
  - `Appointment::ACTIVE_STATUSES` = iptal hariç hepsi.

- [x] **Step 1: Başarısız testleri yaz**

```php
it('blocks overlapping appointments for the same staff member at the database level', function () {
    [$tenant, $staff, $offer, $customer] = bookingFixture();      // helper in tests/Pest.php
    app(CurrentTenant::class)->set($tenant);
    $at = fn (string $s, string $e) => Appointment::factory()->for($staff)->for($offer)->for($customer)
        ->make(['starts_at' => $s, 'ends_at' => $e, 'blocked_until' => $e])->save();

    $at('2027-01-04 07:00:00+00', '2027-01-04 07:30:00+00');

    expect(fn () => DB::transaction(fn () => $at('2027-01-04 07:15:00+00', '2027-01-04 07:45:00+00')))
        ->toThrow(QueryException::class, 'appointments_no_overlap');
});

it('allows back-to-back and cancelled overlaps', function () {
    // 07:00-07:30 confirmed, 07:30-08:00 confirmed → ok; cancelled 07:00-07:30 + confirmed 07:00-07:30 → ok
});

it('allows the same time for different staff members', function () { /* … */ });

it('rejects working hours that end before they start', function () { /* QueryException */ });
```

`RlsCoverageTest` bu görevden sonra 8 tabloyu kapsar ve geçmelidir.

`bookingFixture()` yardımcısı tests/Pest.php'ye eklenir. Bir kiracı, bir personel (Pzt–Cmt 09:00–18:00), 30 dakikalık bir hizmet ve bir müşteri oluşturur ve `[$tenant, $staff, $offer, $customer]` döndürür.

- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter=BookingSchemaTest` → FAIL
- [x] **Step 3: Kodu yaz.** Migration, enum'lar, modeller (`BelongsToTenant`, cast'ler, ilişkiler) ve factory'ler. Pivot tablonun tenant_id'si, `belongsToMany(...)->withPivotValue('tenant_id', fn () => CurrentTenant::id())` ile doldurulur, Laravel 13'te desteklenmiyorsa özel pivot modeliyle.
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → tüm testler PASS (RlsCoverageTest dahil)
- [x] **Step 5: Commit.** `feat: randevu veri modeli (personel, saatler, teklifler, müşteriler, randevular) ve çakışma kısıtı`

---

### Task 3: Müsaitlik motoru

**Files:**
- Create: `app/Booking/{AvailabilityService,Slot}.php`
- Test: `tests/Feature/AvailabilityTest.php`

**Interfaces:**
- Consumes: Task 2 modelleri.
- Produces:
  - `final readonly class Slot { public CarbonImmutable $start; /** @var list<int> */ public array $staffIds; }` (start UTC)
  - `AvailabilityService::slots(Offer $offer, CarbonImmutable $localDate, ?StaffMember $staff = null, ?CarbonImmutable $now = null): list<Slot>`
    - `$localDate` kiracının saat diliminde bir gündür.
    - `$staff` null ise teklifi veren tüm aktif personel değerlendirilir. Aynı başlangıç saati personeller arasında birleştirilir ve `staffIds` listesi o saatte uygun olan personelleri tutar.
  - `AvailabilityService::isOffered(Offer $offer, CarbonImmutable $startUtc, ?StaffMember $staff, ?CarbonImmutable $now = null): bool`

**Algoritma (kodu imza ve testler belirlemiyor):**

```
for each eligible staff (active, linked to offer):
  for each working_hours range r on localDate.isoWeekday:
    rangeStart = localDate at r.starts_at (tenant tz) → UTC ; rangeEnd likewise
    t = rangeStart
    while t + duration + buffer <= rangeEnd:
      if t >= now + min_notice and localDate <= today(tenant tz) + max_advance_days
         and no active appointment of staff overlaps [t, t+duration+buffer)
         and no time_off of staff overlaps [t, t+duration):
           add (t, staff)
      t += slot_step
merge by t, sort ascending
```

Yaz saati değişen günde yerel saatleri Carbon'un `setTimeFromTimeString` ile tenant tz'de kur, sonra UTC'ye çevir. Var olmayan yerel saatleri (ileri sarma) Carbon kaydırır. Aynı UTC anı iki kez eklenmemelidir.

- [x] **Step 1: Başarısız testleri yaz.** Tüm testler sabit `$now` verir (`2027-01-04 06:00 UTC` = Pazartesi 09:00 İstanbul öncesi; tenant tz Europe/Istanbul):

```php
it('offers every step inside working hours', function () {
    // Pzt 09:00–18:00, 30 dk hizmet, adım 15, min_notice 0 → ilk 09:00, son 17:30, toplam 35 slot
    expect(collect($slots)->map(fn ($s) => $s->start->tz('Europe/Istanbul')->format('H:i'))->first())->toBe('09:00');
    expect(count($slots))->toBe(35);
});
it('honours the buffer after a service', fn () => /* 30+15 buffer → son başlangıç 17:15 */);
it('skips times taken by an active appointment but not by a cancelled one', fn () => /* … */);
it('skips time off', fn () => /* … */);
it('respects minimum notice', fn () => /* now 09:10 local, notice 60 → ilk 10:15 */);
it('returns nothing beyond the maximum advance window', fn () => /* localDate today+61 → [] */);
it('returns nothing on a day without working hours', fn () => /* Pazar → [] */);
it('splits ranges around a break', fn () => /* 09–12 ve 13–18 → 12:00 başlangıç yok, 11:30 var */);
it('merges staff for "anyone" and lists who is free', fn () => /* iki personel, biri 10:00 dolu → 10:00 slot staffIds=[ikinci] */);
it('does not spill into the next day', fn () => /* 22:00–23:59 aralığı, 60 dk hizmet → son 22:45 (adım 15), 23:00 yok */);
it('handles a DST change day', function () {
    // tenant tz Europe/Berlin, 2027-03-28 (Pazar, ileri sarma 02:00→03:00), saatler 01:00–05:00, 60 dk, adım 30
    // beklenen yerel başlangıçlar: 01:00, 03:00, 03:30, 04:00 (02:xx yok), tümü benzersiz UTC
});
it('isOffered accepts an offered start and rejects off-step, past and taken ones', fn () => /* … */);
it('ignores inactive staff and staff not linked to the offer', fn () => /* … */);
```

- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter=AvailabilityTest` → FAIL
- [x] **Step 3: `AvailabilityService` ve `Slot`'u yaz.** Personelin o günkü randevuları ve izinleri tek sorguda çekilir (N+1 yok).
- [x] **Step 4: Testleri çalıştır.** Aynı filtre → PASS. `php artisan test` → tüm testler PASS
- [x] **Step 5: Commit.** `feat: müsaitlik motoru (çalışma saatleri, tampon, izin, önceden alma penceresi, yaz saati)`

---

### Task 4: Randevu oluşturma ve telefon normalleştirme

**Files:**
- Create: `app/Support/PhoneNumber.php`, `app/Booking/{BookAppointment,CustomerData,SlotTaken,SlotNotOffered,StaffAssigner}.php`
- Test: `tests/Unit/PhoneNumberTest.php`, `tests/Feature/BookAppointmentTest.php`

**Interfaces:**
- Consumes: `AvailabilityService::isOffered`, `AvailabilityService::slots` (Task 3)
- Produces:
  - `PhoneNumber::normalize(string $input, string $country = 'TR'): ?string`. E.164 döner, geçersizse null.
    - TR kuralları: `0532 123 45 67`, `532 123 45 67`, `+90 532…`, `90532…` → `+905321234567`. Sadece 5xx (cep) ve 2xx/3xx/4xx (sabit) 10 haneli numaralar kabul edilir.
    - `+` ile başlayan diğer ülkeler: rakamlar 8–15 hane.
  - `final readonly class CustomerData { string $name; string $phone /* E.164 */; ?string $email; }`
  - `BookAppointment::handle(Offer $offer, ?StaffMember $staff, CarbonImmutable $startUtc, CustomerData $customer, LocationMode $location, ?CarbonImmutable $now = null): Appointment`
    - Kiracı bağlamı yoksa `MissingTenantContext` fırlatır.
    - Teklif aktif değil, hizmet değil ya da `payment_mode !== unpaid` ise (Faz 2) `SlotNotOffered` fırlatır.
    - `location`, teklifin `location_mode` alanına uymuyorsa `SlotNotOffered` fırlatır.
    - `$staff === null` ise `StaffAssigner::pick(list<int> $staffIds, CarbonImmutable $localDate): StaffMember` ile personel seçilir: o gün en az randevusu olan, eşitlikte `sort`'u küçük olan.
    - `isOffered(...)` false ise `SlotNotOffered` fırlatır.
    - Transaction içinde müşteri bulunur ya da oluşturulur (`tenant_id + phone`, ad güncellenir), randevu `confirmed` olarak eklenir. `ends_at = start + duration`, `blocked_until = ends_at + buffer`, fiyat tekliften kopyalanır.
    - `appointments_no_overlap` ihlali `SlotTaken` olarak yeniden fırlatılır.

- [x] **Step 1: Başarısız testleri yaz**

```php
// PhoneNumberTest
it('normalizes Turkish mobile formats', function (string $in) {
    expect(PhoneNumber::normalize($in))->toBe('+905321234567');
})->with(['0532 123 45 67', '5321234567', '+90 (532) 123-45-67', '905321234567']);
it('rejects junk and short numbers', fn ($in) => expect(PhoneNumber::normalize($in))->toBeNull())
    ->with(['', 'abc', '0532 123', '0123 456 78 90', '+1']);
it('keeps foreign E.164 numbers', fn () => expect(PhoneNumber::normalize('+49 151 2345 6789'))->toBe('+4915123456789'));
```

```php
// BookAppointmentTest (now sabit: 2027-01-04 06:00 UTC)
it('books an offered slot as confirmed and creates the customer', function () { /* status confirmed, blocked_until = ends+buffer, customer phone E.164 */ });
it('reuses the customer by phone and updates the name', fn () => /* … */);
it('rejects a start that is not an offered slot', function (string $startLocal) {
    // geçmiş, min_notice içinde, max_advance ötesinde, adım dışı (09:07), mesai dışı
})->with(['2027-01-04 08:00', '2027-01-04 09:30', '2027-03-10 10:00', '2027-01-04 10:07', '2027-01-04 19:00'])
  ->throws(SlotNotOffered::class);
it('picks the least busy staff member for "anyone"', fn () => /* … */);
it('turns an exclusion violation into SlotTaken', function () {
    // isOffered'ı geçecek şekilde aynı slotu iki kez book et; ikinci çağrıdan önce availability
    // kontrolünü atlatmak için ilk randevuyu doğrudan DB'ye ekle (yarışı taklit eder)
})->throws(SlotTaken::class);
it('refuses paid services in this phase', fn () => /* payment_mode full → SlotNotOffered */);
it('refuses a location the offer does not support', fn () => /* in_person-only + online → SlotNotOffered */);
```

- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter='PhoneNumberTest|BookAppointmentTest'` → FAIL
- [x] **Step 3: Kodu yaz.** `SlotTaken`, `QueryException` mesajında `appointments_no_overlap` geçtiğinde fırlatılır. Diğer `QueryException`'lar olduğu gibi yükselir.
- [x] **Step 4: Testleri çalıştır.** Aynı filtre → PASS. `php artisan test` → PASS
- [x] **Step 5: Commit.** `feat: randevu oluşturma, personel atama, telefon normalleştirme`

---

### Task 5: Yeni esnafa varsayılanlar ve personel limiti

**Files:**
- Create: `app/Tenancy/TenantDefaults.php`, `app/Tenancy/StaffLimit.php`
- Modify: `RegisterTenant::handleRegistration` (kayıttan sonra `TenantDefaults::apply` çağrılır)
- Test: `tests/Feature/TenantDefaultsTest.php`

**Interfaces:**
- Produces:
  - `TenantDefaults::apply(Tenant $tenant, User $owner): void`. Kiracı bağlamında çalışır (`CurrentTenant::run`) ve şunları oluşturur:
    - `user_id = owner` olan, adı kullanıcının adı olan bir StaffMember
    - Pazartesi–Cumartesi 09:00–18:00 çalışma saatleri
    - `headline = tenant name` olan boş bir TenantProfile
  - `StaffLimit::canAdd(Tenant $tenant): bool`. Aktif personel sayısı `Entitlements::limit(Staff)` değerinden küçükse true döner, null limit sınırsız sayılır.
  - `StaffLimit::assertCanActivate(Tenant $tenant): void`. Limit aşılıyorsa `ValidationException(['is_active' => __('staff.limit_reached', ['limit' => N])])` fırlatır.

- [x] **Step 1: Başarısız testleri yaz**
  - Kayıt sonrası 1 personel, 6 çalışma saati satırı ve 1 profil oluşur.
  - Başlangıç paketinde 2. aktif personel eklenemez.
  - Standart pakette 5. personel eklenebilir, 6. eklenemez.
  - Profesyonel pakette 20 personel eklenebilir.
  - Pasif personel limite sayılmaz.
- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter=TenantDefaultsTest` → FAIL
- [x] **Step 3: Kodu yaz.**
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → PASS
- [x] **Step 5: Commit.** `feat: yeni esnafa varsayılan personel, saatler, profil; personel limiti`

---

### Task 6: Esnaf paneli: Personel ve Hizmetler

**Files:**
- Create:
  - `app/Filament/Esnaf/Resources/StaffMembers/*`: liste, oluşturma, düzenleme. Formda ad, aktif mi, sıra ve çalışma saatleri için Repeater (gün, başlangıç, bitiş) bulunur. İzinler relation manager ile yönetilir.
  - `app/Filament/Esnaf/Resources/Offers/*`: hizmetler. Formda ad, açıklama, kategori, görsel, fiyat (TL), indirimsiz fiyat, süre, tampon, yer, personel (çoklu seçim), aktif ve sıra bulunur. `payment_mode` alanı gizlidir ve `unpaid` değerini alır.
  - `lang/tr/{staff,offers}.php`
- Test: `tests/Feature/StaffResourceTest.php`, `tests/Feature/OfferResourceTest.php`

**Interfaces:**
- Consumes: `StaffLimit` (Task 5), `DecimalInput` (Faz 1), `Terminology`. Menü ve etiketlerde "Usta / Uzman / Ekip üyesi" ifadeleri bu sınıftan gelir.
- Produces: Esnaf panelinde iki menü öğesi. Kaynaklar Filament tenancy ile kendiliğinden kapsamlanır.

- [x] **Step 1: Başarısız testleri yaz**
  - Esnaf personel oluşturur ve çalışma saatlerini kaydeder.
  - Başka bir kiracının personelini listede görmez. Düzenleme sayfasına giderse 404 alır.
  - Limit dolunca oluşturma formu `is_active` alanında hata verir.
  - Hizmet "350" girilince 35000 kuruş olarak kaydedilir.
  - Hizmete atanan personel pivot tablosunda doğru `tenant_id` ile yer alır.
  - Süre zorunludur ve 5–600 dakika aralığındadır.
  - Personel listesinin başlığı berberde "Ustalar", diyetisyende "Uzmanlar" olur.
- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter='StaffResourceTest|OfferResourceTest'` → FAIL
- [x] **Step 3: Kodu yaz.** Görsel yükleme `public` disk, `offers/` dizini, en fazla 2 MB, jpg/png/webp. S3'e geçiş Faz 9'da.
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → PASS
- [x] **Step 5: Commit.** `feat: esnaf paneli personel ve hizmet yönetimi`

---

### Task 7: Esnaf paneli: Randevular ve Müşteriler

**Files:**
- Create:
  - `app/Filament/Esnaf/Resources/Appointments/*`:
    - Liste: tarih ve saat (kiracı tz), müşteri, hizmet, personel, durum. Varsayılan filtre "bugün ve sonrası". Tarih aralığı, personel ve durum filtreleri.
    - Eylemler: "Gelmedi", "Tamamlandı", "İptal et" (onaylı).
    - Elle randevu oluşturma `BookAppointment` üzerinden yapılır, ama `min_notice` uygulanmaz: `now` parametresi geçmişe çekilir. Bu bir [Karar/plan], gerekçesi esnafın telefonla aldığı randevuyu girebilmesi.
  - `app/Filament/Esnaf/Resources/Customers/*`: liste ve arama (ad, telefon). Detayda geçmiş randevular.
  - `lang/tr/{appointments,customers}.php`
- Test: `tests/Feature/AppointmentResourceTest.php`

**Interfaces:**
- Consumes: `BookAppointment`, `AvailabilityService` (Task 3–4)

- [x] **Step 1: Başarısız testleri yaz**
  - Liste kiracının saat diliminde `04.01.2027 09:00` gösterir.
  - "İptal et" durumu `cancelled` yapar ve o saati yeniden müsait hale getirir (`AvailabilityService` ile doğrulanır).
  - "Gelmedi" sadece başlamış randevularda görünür.
  - Elle oluşturulan randevu 30 dakika sonrası için bile kabul edilir.
  - Dolu saate elle oluşturma form hatası verir, 500 vermez.
  - Başka kiracının randevusu görünmez.
- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter=AppointmentResourceTest` → FAIL
- [x] **Step 3: Kodu yaz.**
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → PASS
- [x] **Step 5: Commit.** `feat: esnaf paneli randevu ve müşteri ekranları`

---

### Task 8: Herkese açık sayfa: yönlendirme, Bio ve Mağaza

**Files:**
- Create:
  - `app/Http/Middleware/ResolvePublicTenant.php`
  - `app/Http/Controllers/PublicPageController.php`
  - `resources/views/public/{layout,page}.blade.php`, `resources/views/public/partials/{bio,store,offer-card}.blade.php`
  - `resources/css/public.css`
  - `lang/tr/public.php`
- Modify: `routes/web.php`, `vite.config.js` (public.css girişi), `config/platform.php` (`root_domain` => env('PLATFORM_ROOT_DOMAIN', 'platform.test')), `.env.example`, `tests/TestCase.php` (`$this->withoutVite()`)
- Test: `tests/Feature/PublicPageTest.php`

**Interfaces:**
- Produces:
  - **Rotalar** (web.php'nin en sonunda; slug deseni `SlugGenerator::PATTERN`'ın büyük harfe izin veren hali):

```php
Route::domain('{slug}.'.config('platform.root_domain'))->middleware(ResolvePublicTenant::class)->group(fn () => [
    Route::get('/', [PublicPageController::class, 'bio'])->name('public.sub.bio'),
    Route::get('/magaza', [PublicPageController::class, 'store'])->name('public.sub.store'),
]);
Route::middleware(ResolvePublicTenant::class)->group(fn () => [
    Route::get('/{slug}', [PublicPageController::class, 'bio'])->name('public.bio'),
    Route::get('/{slug}/magaza', [PublicPageController::class, 'store'])->name('public.store'),
])->where(['slug' => '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*']);
```

  - **`ResolvePublicTenant`:**
    - Slug küçük harf değilse aynı yola 301 yönlendirme yapar.
    - Slug ayrılmışsa 404 verir.
    - Aktif kiracı bulunamazsa 404 verir.
    - Kiracı bulunursa `Rls::setBypass(false)` çağırır, `CurrentTenant::set` ile bağlamı kurar ve `app()->setLocale($tenant->locale)` ile dili ayarlar. Kiracıyı `$request->attributes->set('tenant', …)` ile isteğe ekler.
  - **`PublicPageController::bio|store(Request): View`.** İkisi de aynı `public.page` görünümünü kullanır, yalnızca `initialView` değişir (`bio` | `store`).
    - Görünüme verilenler: `tenant`, `profile`, `offers` (aktif, `sort` sırasıyla), `categories`, `storeCount`.
  - **Görünüm** (onaylanan A tasarımı):
    - Profil başlığı ve altında yapışık `Bio | Mağaza · N` düğmesi. `storeCount === 0` ise düğme gizlenir.
    - Alpine `x-data="{ view: '{{ $initialView }}' }"`. Düğme görünümü değiştirir ve `history.pushState` ile adresi `/{slug}` ↔ `/{slug}/magaza` arasında günceller. `popstate` olayı dinlenir.
    - Mağaza bölümünde arama kutusu (istemci tarafında filtreler), kategori çipleri ve iki sütunlu kart düzeni bulunur.
    - Kartta "Randevu al" düğmesi, Task 10'daki randevu penceresini açar.
    - Bio bölümünde tanıtım metni, sosyal medya ikonları, linkler, öne çıkan "Randevu al" düğmesi (mağazaya geçer), adres ve harita, yorumlar ve WhatsApp düğmesi (`https://wa.me/<E.164 rakamları>`) bulunur.
    - Ücretsiz pakette altta "platform ile oluşturuldu" yazısı çıkar (`Entitlements::can(RemoveBranding)` false ise).

- [x] **Step 1: Başarısız testleri yaz**
  - `/kadirberber` 200 döner, Bio görünümünde açılır ve kiracının adı sayfada geçer.
  - `/kadirberber/magaza` aynı sayfayı `initialView=store` ile açar.
  - `/KadirBerber/magaza` → 301 ile `/kadirberber/magaza`'ya yönlenir.
  - Bilinmeyen slug ve askıdaki kiracı 404 verir.
  - `/admin/login`, `/panel/login` ve `/up` hâlâ kendi sayfalarını döndürür (public rota onları yutmaz).
  - Ayrılmış bir kelime slug deseninden geçse bile (`/destek`) 404 verir.
  - Aktif teklif yokken "Mağaza" düğmesi görünmez. 3 teklifte `Mağaza · 3` görünür.
  - Pasif teklif listelenmez.
  - Başka kiracının teklifi asla görünmez (RLS bağlamı doğru).
  - `kadirberber.platform.test/` ve `/magaza` aynı içeriği sunar.
  - Ücretsiz pakette marka yazısı görünür, Standart pakette görünmez.
- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter=PublicPageTest` → FAIL
- [x] **Step 3: Kodu yaz.**
  - Tailwind 4 kullanılır. `npm install` ve `npm run build` çalıştırılır. Build çıktısı (`public/build`) git dışında kalır.
  - Sayfa mobil önceliklidir: 360 px genişlikte yatay kaydırma olmamalı. `theme_color` CSS değişkeni olarak uygulanır.
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → PASS
- [x] **Step 5: Elle kontrol et.**
  - `php artisan serve` ve `npm run dev` çalıştırılır. Tarayıcıda `/{slug}` açılır, düğme Bio ↔ Mağaza geçişi yapar, adres değişir, geri tuşu çalışır.
  - Kullanıcıya bağlantı verilir. Ekran görüntüsü alınamazsa kontrol listesi sunulur.
- [x] **Step 6: Commit.** `feat: herkese açık esnaf sayfası (Bio / Mağaza, alt alan adı, yönlendirmeler)`

---

### Task 9: Esnaf paneli: "Sayfam"

**Files:**
- Create: `app/Filament/Esnaf/Pages/EditPage.php` (tenant profile + randevu ayarları formu), `lang/tr/page.php`
- Test: `tests/Feature/EditPageTest.php`

**Interfaces:**
- Consumes: `TenantProfile`, `Tenant` booking sütunları
- Produces: Panel menüsünde "Sayfam" öğesi. Sayfa iki bölümden oluşur:
  - **Profil:**
    - Başlık, tanıtım metni, avatar, kapak, tema rengi
    - Sosyal hesaplar: Instagram, TikTok, YouTube, Facebook, web sitesi
    - Linkler: Repeater, label + url
    - Yorumlar: Repeater, yazar + metin + puan 1–5
    - Adres, harita linki, WhatsApp numarası
  - **Randevu ayarları:** en kısa önceden alma süresi (dakika, 0–10080), en uzak alma süresi (gün, 1–365), saat aralığı adımı (5, 10, 15, 20, 30 ya da 60).

  Sayfanın üstünde "Sayfamı görüntüle" linki bulunur.

- [x] **Step 1: Başarısız testleri yaz**
  - Kaydedilen tanıtım metni ve linkler herkese açık sayfada görünür.
  - `javascript:alert(1)` linki form hatası verir. Yalnızca `http(s)://` kabul edilir.
  - Tanıtım metnindeki `<script>` sayfada kaçışlı (escaped) görünür.
  - WhatsApp numarası E.164'e çevrilir. Geçersiz numara form hatası verir.
  - Saat aralığı adımı 7 seçilemez.
  - Randevu ayarları kaydedilince `AvailabilityService` sonucu değişir (min notice).
- [x] **Step 2: Testleri çalıştır.** `php artisan test --filter=EditPageTest` → FAIL
- [x] **Step 3: Kodu yaz.**
- [x] **Step 4: Testleri çalıştır.** `php artisan test` → PASS
- [x] **Step 5: Commit.** `feat: esnaf paneli "Sayfam" (bio içerikleri ve randevu ayarları)`

---

### Task 10: Randevu penceresi (herkese açık, ödemesiz)

**Files:**
- Create: `app/Livewire/BookingSheet.php`, `resources/views/livewire/booking-sheet.blade.php`, `lang/tr/booking.php`
- Modify: `resources/views/public/partials/offer-card.blade.php` (açma düğmesi), `resources/views/public/page.blade.php` (bileşenin yerleşimi)
- Test: `tests/Feature/BookingSheetTest.php`

**Interfaces:**
- Consumes: `AvailabilityService`, `BookAppointment`, `PhoneNumber`, `ResolvePublicTenant`. Livewire istekleri için kiracı bileşenin `tenantId` özelliğinden yeniden çözülür. Sorgulardan önce `CurrentTenant::set` çağrılır ve bypass kapatılır. Bu kural bileşenin `boot()` hook'una yazılır.
- Produces:
  - **`BookingSheet` Livewire bileşeni.** Herkese açık sayfaya tek kez yerleştirilir ve olayla açılır: `$dispatch('open-booking', { offerId })`.
  - **Durum alanları:** `#[Locked] tenantId`, `offerId`, `date` (Y-m-d, kiracı tz), `staffId` (null = Farketmez), `time` (H:i), `location`, `name`, `phone`, `step` (`pick` → `details` → `done`).
  - **`dates()`:** Bugünden itibaren 14 gün listelenir. Slot'u olmayan günler pasif görünür.
  - **`slots()`:** `AvailabilityService::slots(...)` sonucunu yerel `H:i` biçiminde döner.
  - **`book()`:**
    - Önce doğrulama yapılır: ad 2–80 karakter, telefon `PhoneNumber::normalize` sonucu null olmamalı.
    - Ardından `BookAppointment::handle` çağrılır.
    - `SlotTaken` olursa "Bu saat az önce doldu, başka bir saat seçin" mesajı gösterilir, saat listesi yenilenir ve `step=pick` olur.
    - `SlotNotOffered` olursa "Bu hizmet şu an randevuya açık değil" ya da "Seçtiğiniz saat artık uygun değil" mesajı gösterilir.
    - Başarılı olursa `step=done` olur ve özet gösterilir: tarih, saat, hizmet, personel, adres ya da online bilgisi.
  - Personel seçimi yalnızca hizmeti birden fazla personel veriyorsa gösterilir. "Farketmez" ilk seçenektir.

- [ ] **Step 1: Başarısız testleri yaz** (`Livewire::test` ile; `now` `Carbon::setTestNow` ile sabit)
  - Pencere açılınca ilk uygun gün seçilir ve saatler listelenir.
  - Saat seçilip ad ve telefon girilince randevu `confirmed` olarak oluşur ve `step=done` olur.
  - Telefon `0532 123 45 67` girilince müşteri `+905321234567` olarak kaydedilir.
  - Geçersiz telefon alan hatası verir.
  - Saat seçildikten sonra başkası aynı saati alırsa `SlotTaken` mesajı görünür, 500 olmaz.
  - `rejects booking an offer deactivated after the sheet opened`
  - Başka kiracının `offerId`'si gönderilirse bulunamaz ve hata mesajı görünür, sızıntı olmaz.
  - `tenantId` istemciden değiştirilemez (`#[Locked]`).
  - Tek personelli hizmette personel seçimi görünmez.
- [ ] **Step 2: Testleri çalıştır.** `php artisan test --filter=BookingSheetTest` → FAIL
- [ ] **Step 3: Kodu yaz.** Mobilde alttan açılan pencere (bottom sheet), masaüstünde ortalanmış modal. Sayfadan çıkılmaz.
- [ ] **Step 4: Testleri çalıştır.** `php artisan test` → PASS
- [ ] **Step 5: Elle kontrol et.** Tarayıcıda uçtan uca randevu alınır: sayfa → mağaza → hizmet → saat → bilgiler → tamam. Ardından esnaf panelindeki Randevular listesinde görünür.
- [ ] **Step 6: Commit.** `feat: herkese açık randevu penceresi (ödemesiz)`

---

### Task 11: Faz kapısı

- [ ] **Step 1:** `php artisan test` → tüm testler PASS
- [ ] **Step 2:** `vendor/bin/pint --test` → PASS
- [ ] **Step 3:** `npm run build` → başarılı
- [ ] **Step 4:** `git status` temiz ve `git remote -v` boş olmalı. Planın tüm kutuları `[x]` olmalı.
- [ ] **Step 5:** Bağımsız faz incelemesi (Native yöntem) yapılır. Kritik ve önemli bulgular tek turda, test önce gelecek şekilde düzeltilir.
- [ ] **Step 6:** `git tag faz-02-tamam`, ardından `PROGRESS.md` güncellenir (Faz 2 tamamlandı, Faz 3 onay bekliyor).
- [ ] **Step 7: DUR.** Kullanıcıya faz özeti verilir ve "devam" beklenir.
