# Faz 11: Ertelenen küçük işler — Uygulama planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** PROGRESS.md ve yol haritasında birikmiş, dış hesap gerektirmeyen ve koddan doğrulanmış küçük hataları kapatmak.

**Architecture:** Yeni modül yok. Her görev var olan bir sınıfı yerinde düzeltir ve kendi testini ekler. Kalıplar aynı kalır: kuyruk işleri id taşır ve `CurrentTenant::run()` içinde çalışır, sağlayıcı hataları `InvoiceError` olur.

**Tech Stack:** PHP 8.4, Laravel, Filament v5, Livewire, Pest, PostgreSQL 17.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§7 erteleme, §8 Google, §9 WhatsApp, §14 saklama). Maddelerin kaynağı: `docs/superpowers/PROGRESS.md` "Notlar" ve yol haritasındaki "devredilenler" bölümleri.

## Global Constraints

- Testler `php artisan test` ile `platform_test` veritabanına gider. `--env=testing` **kullanılmaz** (geliştirme veritabanını siler).
- VAPID/push testleri için önce: `export OPENSSL_CONF="$(dirname "$(php -r 'echo PHP_BINARY;')")/extras/ssl/openssl.cnf"`.
- Kullanıcıya görünen metin `lang/tr` ve `lang/en` içinde, ikisine birden yazılır.
- Her görev sonunda: `vendor/bin/pint` (değişen dosyalar), yerel commit, `main`'e push, PROGRESS.md güncelleme.

## Koddan doğrulanmış, bu fazda kapatılanlar

| # | Madde | Kaynak |
|---|---|---|
| 1 | `league/csv` DoS uyarısı (`composer audit`) | PROGRESS bağımlılık notu |
| 2 | Erteleme, randevunun kendi saatiyle çakışan yeni saati reddediyor | Faz 4 ertelenen |
| 3 | Randevu başka personele geçince Google etkinliği eskinin takviminde kalıyor | Faz 7 sonra (küçük) |
| 4 | Aynı WABA'daki başka numaraya gelen mesaja asistan yanıt veriyor | Faz 10 yapay zekâ ertelenen |
| 5 | Paraşüt API çağrısında ağ hatası 500 veriyor; boş `data.id` hata sayılmıyor; tam iade edilmiş siparişte "Kesilemedi" | Faz 10 e-arşiv ertelenen |
| 6 | Randevu penceresindeki KVKK linki kendi alan adında `/{slug}/kvkk`'ya gidiyor | Faz 8 sonra (küçük) |
| 7 | Superadmin panelinde tarihler UTC | Faz 8 sonra (küçük) |
| 8 | `ai_conversations` satırları budanmıyor | Faz 10 yapay zekâ ertelenen |

## Bu fazda kapsam dışı (bilerek)

- Koddan bakınca zaten kapanmış: erteleme bozuk tarihle 500 (`MyBookings::localDate`), zil bildirimlerinin işletmeye göre süzülmesi (`TenantDatabaseNotifications`). PROGRESS'ten silinir.
- Dış hesap ya da avukat isteyenler (iyzico, Meta, Paraşüt staging, PayTR, yasal metin, `ConsentDocuments` dili).
- `Tenant::paymentAccount()` hasOne: tek kullanımı `exists()` sorgusu, doğru çalışıyor; görünüş meselesi.
- `RequireOwnerMfa` Livewire güncellemelerinde: ödeme bilgisi girmeden önce zaten 2FA isteniyor (`missingBeforePayout`), açık sekme bir sonraki sayfa yüklemesinde yakalanıyor.

## Review Focus

1. Erteleme: yeni saat eski saatle kısmen çakışıyor ve araya **başka** bir randevu giriyor → o başka randevu yüzünden yine reddedilmeli (yalnızca kendi satırı yok sayılır). Task 2 testi.
2. Google: yeni personelin takvimi bağlı değil, eskininki bağlı → etkinlik eskiden silinmeli, yenide oluşturulmamalı. Task 3 testi.
3. Google: eski personelin bağlantısı koptu (revoked) → silme denenmez, `google_event_id` temizlenir, yeni personele yazma yine çalışır. Task 3 testi.
4. Webhook: `metadata` alanı hiç gelmiyor → mesaj eskisi gibi işlenmeli (Meta her zaman gönderir, ama eski bir yük kırılmasın). Task 4 testi.
5. Paraşüt: ağ hatası iş içinde (`IssueInvoiceJob`) tekrar denenebilir olmalı, bağlantıyı koparmamalı. Task 5 testi.

---

### Task 1: `league/csv` güvenlik güncellemesi

**Files:**
- Modify: `composer.lock`

- [x] **Step 1:** `composer update league/csv --with-dependencies`
- [x] **Step 2:** `composer audit` → "No security vulnerability advisories found".
- [x] **Step 3:** `php artisan test --filter=Export` (Excel/CSV dışa aktarma testleri) → PASS.
- [x] **Step 4:** Commit: `chore: league/csv güvenlik güncellemesi`

### Task 2: Erteleme kendi saatini engellemesin

**Files:**
- Modify: `app/Booking/AvailabilityService.php` (`slots`, `isOffered`, `busyIntervals`)
- Modify: `app/Booking/RescheduleAppointment.php:37`
- Modify: `app/Livewire/MyBookings.php` (`rescheduleDates`, `rescheduleTimes`)
- Test: `tests/Feature/CancelRescheduleTest.php`, `tests/Feature/MyBookingsTest.php`

**Interfaces:**
- Produces: `AvailabilityService::slots(Offer $offer, CarbonImmutable $localDate, ?StaffMember $staff = null, ?CarbonImmutable $now = null, ?int $minNoticeMinutes = null, ?int $ignoreAppointmentId = null): array` ve `isOffered(..., ?int $minNoticeMinutes = null, ?int $ignoreAppointmentId = null): bool`. Son parametre verilince o randevu meşgul sayılmaz (`busyIntervals` sorgusunda `whereKeyNot`).

- [x] **Step 1: Failing test** `CancelRescheduleTest`: `it('moves an appointment to a time that overlaps its own current slot')` — 60 dk hizmet, 10:00'daki randevu 10:30'a ertelenir; `starts_at` yerel 10:30, `reschedule_count` 1.
- [x] **Step 2: Failing test** aynı dosyada `it('still refuses a time that overlaps another appointment while ignoring its own')` — 10:00 randevusu ve 11:00'de başka randevu; 10:30'a erteleme `SlotNotOffered` atar.
- [x] **Step 3:** `php artisan test --filter=CancelRescheduleTest` → ilk test FAIL (SlotNotOffered), ikincisi PASS.
- [x] **Step 4:** Parametreyi ekle; `RescheduleAppointment` `$appointment->id`'yi geçirir; `MyBookings::rescheduleDates/rescheduleTimes` de `$appointment->id`'yi geçirir (müşteri listede o saati görsün).
- [x] **Step 5: Test** `MyBookingsTest`: `it('offers times that overlap the appointment being moved')` — erteleme açıkken `times` listesinde randevunun 30 dk sonrası var.
- [x] **Step 6:** `php artisan test --filter="CancelRescheduleTest|MyBookingsTest|Availability"` → PASS.
- [x] **Step 7:** Commit: `fix: erteleme randevunun kendi saatiyle çakışan saati kabul eder`

### Task 3: Personel değişince Google etkinliği eskinin takviminden silinsin

> **Atlandı (uygulama sırasında karar):** Kodda randevunun `staff_member_id`'sini değiştiren bir yol yok (panelde yalnızca oluşturma sayfası, takvim salt görüntü, müşteri ertelemesi aynı personelde). Hata bugün oluşamaz. Personel taşıma özelliği eklenirse bu görev o özellikle birlikte yapılır.

**Files:**
- Modify: `app/Google/SyncAppointmentEvent.php`
- Modify: `app/Messaging/AppointmentObserver.php` (`updated`, `syncCalendar`)
- Test: `tests/Feature/GoogleSyncTest.php`

**Interfaces:**
- Produces: `SyncAppointmentEvent::__construct(int $appointmentId, string $tenantId, ?int $previousStaffId = null)`.

İşin sırası: `previousStaffId` verildiyse ve `google_event_id` doluysa, eski personelin `connected` bağlantısıyla `deleteEvent` çağrılır (bağlantı yoksa çağrılmaz), `google_event_id` her durumda null yapılır. Sonra bugünkü akış yeni personelin bağlantısıyla devam eder (yoksa biter). Gözlemci, `staff_member_id` değiştiyse ve `google_event_id` doluysa işi `getOriginal('staff_member_id')` ile, yeni personelin takvimi bağlı olmasa da gönderir. Eski bağlantı `GoogleError` revoked verirse `markRevoked()`, akış durmaz.

- [ ] **Step 1: Failing test** `it('moves the event to the new staff member calendar')` — iki personel de bağlı; personel değişince sahte takvimde eski etkinlik silinmiş, yeni personelin takviminde etkinlik var, `google_event_id` yeni etkinliğin id'si.
- [ ] **Step 2: Failing test** `it('removes the event when the new staff member has no calendar')` — yalnızca eski bağlı; etkinlik silinir, `google_event_id` null.
- [ ] **Step 3: Failing test** `it('clears the event id when the old calendar was revoked')` — eski bağlantı `revoked`; silme çağrısı yok, `google_event_id` null, yeni personele yazılır.
- [ ] **Step 4:** `php artisan test --filter=GoogleSyncTest` → üç yeni test FAIL.
- [ ] **Step 5:** Uygula (yukarıdaki sıra).
- [ ] **Step 6:** `php artisan test --filter=GoogleSyncTest` → PASS.
- [ ] **Step 7:** Commit: `fix: randevu başka personele geçince google etkinliği eski takvimden silinir`

### Task 4: Asistan yalnızca bağlı numaraya gelen mesajı yanıtlasın

**Files:**
- Modify: `app/WhatsApp/HandleWebhook.php` (`messages`, `inbound`)
- Test: `tests/Feature/WhatsAppWebhookTest.php`

`messages()` `$value['metadata']['phone_number_id'] ?? null` değerini `inbound()`'a geçirir. `onConnection` geri çağrısında değer doluysa ve `$c->phone_number_id` ile eşit değilse mesaj atlanır. Değer yoksa eskisi gibi işlenir.

- [x] **Step 1: Failing test** `it('ignores customer messages sent to another number of the same business account')` — `metadata.phone_number_id` bağlantınınkinden farklı; `ai_messages` boş, iş kuyruğa girmez.
- [x] **Step 2: Test** `it('still answers when the payload has no metadata')` — eski yük; mesaj işlenir.
- [x] **Step 3:** `php artisan test --filter=WhatsAppWebhookTest` → ilk test FAIL.
- [x] **Step 4:** Uygula.
- [x] **Step 5:** `php artisan test --filter="WhatsAppWebhookTest|AssistantInboxTest"` → PASS.
- [x] **Step 6:** Commit: `fix: asistan aynı hesaptaki başka numaraya gelen mesajı yanıtlamaz`

### Task 5: Paraşüt ağ hataları ve boş yanıtlar

**Files:**
- Modify: `app/Invoicing/ParasutProvider.php` (`api`, `post`, `check`, `createContact`, `createSalesInvoice`, `startEArchive`)
- Modify: `app/Filament/Esnaf/Pages/Earnings.php:97-108` (fatura sütunu)
- Test: `tests/Feature/ParasutProviderTest.php`, `tests/Feature/InvoiceConnectTest.php`, `tests/Feature/EarningsPageTest.php`

Bütün API çağrıları (`get`/`post`) `ConnectionException`'ı `token()` ile aynı biçimde çevirir: `new InvoiceError('Paraşüt unreachable: ...', 'network', retryable: true)`. Tek bir özel yardımcı yeter: `private function send(Closure $call): Response`. Kayıt oluşturan üç çağrı boş `data.id` dönerse `new InvoiceError('Paraşüt: empty id', 'empty_id', retryable: true)` atar.

- [x] **Step 1: Failing test** `ParasutProviderTest`: `it('turns a network error on an api call into a retryable invoice error')` — `Http::fake(fn () => throw new ConnectionException('timeout'))`; `companies()` `InvoiceError` atar, `code === 'network'`, `retryable === true`.
- [x] **Step 2: Failing test** `it('treats an empty id as an error')` — `contacts` 201 ve `{"data":{}}` döner; `createContact()` `InvoiceError` atar.
- [x] **Step 3: Failing test** `InvoiceConnectTest`: `it('shows a message instead of a server error when paraşüt is unreachable on connect')` — geri dönüşte `/me` ağ hatası; yanıt yönlendirme (500 değil), bağlantı kaydı yok.
- [x] **Step 4:** `php artisan test --filter="ParasutProviderTest|InvoiceConnectTest"` → üç test FAIL.
- [x] **Step 5:** Uygula.
- [x] **Step 6: Koruma testi** `IssueInvoiceTest`: `it('retries an invoice after a network error without disconnecting')` — iş içinde ağ hatası; bağlantı `connected` kalır, fatura `failed` değil. (`IssueInvoice` bugün `ConnectionException`'ı ayrıca yakalıyor; çeviri sonrası `retryable` yoluna düştüğünü sabitler, baştan geçebilir.)
- [x] **Step 7: Failing test** `EarningsPageTest`: `it('shows not issued, not failed, for a fully refunded order without an invoice')` — sipariş `Refunded`, faturası `failed` + `order_not_paid`; sütun "Kesilmedi", açıklama yok, "Yeniden dene" görünmez.
- [x] **Step 8:** Earnings sütununda: sipariş `Refunded` ve fatura `issued` değilse `states.none`, açıklama null. `retry_invoice` görünürlüğüne `$record->status !== OrderStatus::Refunded` eklenir.
- [x] **Step 9:** `php artisan test --filter="Parasut|Invoice|EarningsPageTest"` → PASS.
- [x] **Step 10:** Commit: `fix: paraşüt ağ hatası 500 vermez, boş yanıt hata sayılır, iade edilen siparişte kesilemedi görünmez`

### Task 6: Küçük panel ve sayfa düzeltmeleri

**Files:**
- Modify: `app/Livewire/BookingSheet.php` (yeni `#[Locked] public ?string $kvkkUrl = null;`, mount parametresi)
- Modify: `resources/views/livewire/booking-sheet.blade.php:90` (`route('public.kvkk', $tenantSlug)` yerine `$kvkkUrl ?? route('public.kvkk', $tenantSlug)`)
- Modify: `resources/views/public/page.blade.php:64` (`:kvkk-url="$kvkkUrl"`)
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (`FilamentTimezone::set('Europe/Istanbul')` panel açılışında, `->bootUsing(...)`)
- Test: `tests/Feature/BookingSheetTest.php`, `tests/Feature/AdminLogsTest.php` (ya da tarih gösteren başka bir admin testi)

`kvkkUrl` mount'ta verilir çünkü Livewire güncellemeleri `/livewire/update`'e gider; host oradan bilinmez.

- [x] **Step 1: Failing test** `BookingSheetTest`: `it('links the privacy notice on the visitor host')` — `{slug}.{app_domain}` alt alan adında sayfa açılır; yanıtta `href="/kvkk"` var, `/{slug}/kvkk` yok.
- [x] **Step 2: Failing test** bir admin listesinde 23:30 UTC kaydı ertesi günün tarihiyle (`d.m.Y`, İstanbul) görünür.
- [x] **Step 3:** `php artisan test --filter="BookingSheetTest|AdminLogsTest"` → yeni testler FAIL.
- [x] **Step 4:** Uygula.
- [x] **Step 5:** `php artisan test --filter="BookingSheet|Admin"` → PASS.
- [x] **Step 6:** Commit: `fix: randevu penceresinde kvkk linki ziyaretçinin adresinde; superadmin tarihleri istanbul saatiyle`

### Task 7: Boş kalan yapay zekâ konuşmalarını buda

**Files:**
- Modify: `routes/console.php:42-50` (`bukla:prune`)
- Test: `tests/Feature/CustomerPrivacyTest.php` (bugünkü `bukla:prune` testleri burada)

`ai_messages` silindikten sonra mesajı kalmayan ve `updated_at`'i `messages_months` süresinden eski `ai_conversations` satırları silinir (telefon numarası taşıyorlar). Çıktı satırına dördüncü sayı eklenir.

- [ ] **Step 1: Failing test** `it('prunes assistant conversations left without messages')` — eski ve mesajsız konuşma silinir; eski ama yeni mesajı olan ve yeni ama mesajsız olan kalır.
- [ ] **Step 2:** Test FAIL.
- [ ] **Step 3:** Uygula (`whereNotExists` alt sorgusu, `Rls::bypass` içinde).
- [ ] **Step 4:** Test PASS.
- [ ] **Step 5:** Commit: `fix: mesajı kalmayan yapay zekâ konuşmaları budanır`

### Task 8: Faz kapısı

- [ ] `php artisan test` → hepsi geçiyor (sayı kullanıcıya söylenir).
- [ ] `vendor/bin/pint --test` → temiz.
- [ ] `composer audit` → uyarı yok.
- [ ] Bu plandaki bütün kutular `[x]`.
- [ ] PROGRESS.md: Faz 11 satırı "tamamlandı"; kapanan maddeler "Notlar"dan silinir (kapsam dışı bölümündeki zaten kapanmış iki madde dahil); yol haritası tablosuna Faz 11 satırı.
- [ ] `git tag faz-11-tamam`, push (etiketle).
- [ ] Kullanıcıya özet ve **DUR**.
