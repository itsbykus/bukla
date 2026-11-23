# Faz 6: Esnaf Paneli Tamamı Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Spec §12'deki esnaf paneli eksiksiz çalışır:
- Bugün ekranı, takvim (personel yalnızca kendi takvimini görür) ve müşteri detayı (şifreli notlar, paket bakiyesi, mesaj geçmişi, gelmeme sayısı)
- Kazançlar ve ön muhasebe (Excel ve yazdırılabilir PDF)
- 5 dakikalık ilk kurulum sihirbazı
- Panel içi bildirimler ve telefona kurulan uygulamaya (PWA) giden bildirimler

**Architecture:**
- Yeni ekranlar Filament sayfası ya da kaynağıdır. Hesaplamalar küçük, test edilebilir sınıflarda durur (`App\Panel\*`, `App\Accounting\*`); sayfalar yalnızca gösterir.
- Panel görünümlerindeki Tailwind sınıfları artık derlenir: `resources/css/bukla-panel.css` Tailwind'in yalnızca `utilities` katmanını panel görünümlerini tarayarak üretir. Faz 5'te görülen "sınıf çalışmıyor" sorunu böylece kapanır.
- Ön muhasebe kayıtları (`ledger_entries`) platform satışlarında kendiliğinden oluşur: sipariş ödenince ve iade edilince. Elle kayıt da girilebilir.
- Bildirimler Laravel bildirimleriyle iki kanala gider: Filament'in panel içi zil simgesi (`database`) ve Web Push. Web Push için `minishlink/web-push` paketi eklenir. Gerekçe: şifreli push gönderimi birkaç satırlık bir iş değildir ve elle yazılması risklidir.

**Tech Stack:** Laravel 13, PostgreSQL 17, Filament 5, Livewire 4 + Alpine, Pest 4.
- Kurulu `openspout/openspout` paketi Excel (XLSX) için kullanılır.
- Kurulu `chillerlan/php-qrcode` paketi QR kod için kullanılır. Bugüne kadar başka bir paketin bağımlılığı olarak geliyordu; `composer.json`'a doğrudan yazılır.
- Yeni paket yalnızca `minishlink/web-push`.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§5 personel ve danışan notu, §8 gelmedi işareti, §12 esnaf paneli, §13 güvenlik)

## Global Constraints

- Faz 1–5'in tüm kısıtları geçerli:
  - Yalnızca yerel git kullanılır. Para kuruş cinsinden `int`, zamanlar UTC'dir ve kiracının saat diliminde gösterilir.
  - Metinler `lang/tr`'de "sen" diliyle yazılır. Renkler, köşeler ve gölgeler `tokens.css`'ten gelir.
  - Kiracı tablolarında `tenant_id` + `Rls::enable` + `BelongsToTenant` + bileşik FK kuralları geçerlidir (`RlsCoverageTest`).
  - Kuyruk işleri yalnızca id taşır ve `CurrentTenant::run()` içinde çalışır.
- **Personel görünürlüğü [spec §5]:** `staff` rolündeki kullanıcı yalnızca `staff_members.user_id` kendisi olan personelin randevularını, takvimini ve o randevulardaki müşterileri görür. Owner her şeyi görür. Kazançlar, Ön muhasebe, Ödeme alma, Paketim ve WhatsApp sayfaları yalnızca owner'a açıktır.
  - Kural tek bir yerde durur: `App\Panel\Visibility::appointments(Builder): Builder` ve `customers(Builder): Builder`.
- **Danışan notları [spec §5, §13]:** Uygulama seviyesinde şifrelenir (`encrypted` cast). Owner tüm notları görür; personel yalnızca kendi müşterilerinin notlarını görür. Notlar silinmez, yalnızca eklenir. Her not yazan kişiyi ve zamanı tutar.
- **Kazanç tanımları** (Bugün ekranı ve Kazançlar aynı sınıfı kullanır, `App\Panel\Earnings`):
  - **Bu ay kazanç** = bu ay ödenen siparişlerin `tenantShareMinor()` toplamı + bu ay tamamlanan randevularda salonda alınan tutar. Salonda alınan tutar, randevu fiyatından online ödenen tutar çıkarılarak bulunur; paketten kullanılan randevularda sıfırdır.
  - **Hesaba geçecek** = `Order::awaitingPayout()` siparişlerinin `tenantShareMinor()` toplamı.
  - **Aktarıldı** = `Order::paidOut()` siparişlerinin `tenantShareMinor()` toplamı (bu ay ve tümü).
  - **Gelmeme oranı** = son 90 günde `no_show / (completed + no_show)`, yüzde olarak tam sayıya yuvarlanır. Payda 0 ise "—" gösterilir.
  - "Bu ay", kiracının saat diliminde ayın başından itibaren sayılır.
- **Ön muhasebe kayıtları (`ledger_entries`):**
  - Sipariş ödenince iki kayıt düşülür: `income` (kategori `sales`, tutar = tahsil edilen) ve `expense` (kategori `platform_fee`, tutar = kesinti).
  - Her iade aynı iki kaydı eksi tutarla düşer: tahsil edilenden iade edilen kadar, kesintiden iade edilen kesinti kadar.
  - Otomatik kayıtlar panelde düzenlenemez ve silinemez; yalnızca elle girilenler değişir.
  - Kategoriler sabittir (`config/accounting.php`):
    - Gelir: `sales` (yalnızca otomatik), `service`, `product`, `other_income`
    - Gider: `platform_fee` (yalnızca otomatik), `rent`, `supplies`, `salary`, `tax`, `marketing`, `other_expense`
- **Dışa aktarma:**
  - Excel: `.xlsx`, openspout ile üretilir. Sütunlar: Tarih, Tür, Kategori, Açıklama, Tutar (₺, iki ondalık). Son satırda toplamlar yer alır.
  - PDF: yazdırma stiline sahip bir HTML özet sayfasıdır; tarayıcıda "PDF olarak kaydet" ile alınır. PDF kütüphanesi eklenmez.
- **İlk kurulum [spec §2, §12]:** Kayıttan sonra `tenants.setup_completed_at` boşsa panel her açılışta sihirbaza yönlendirir. Sihirbaz üç adımdır: ilk hizmet → çalışma saatleri → "Sayfan yayında". Meslek kayıtta zaten seçiliyor. Ödeme bilgisi sorulmaz.
- **Bildirim olayları:**
  - Yeni randevu: `confirmed` olarak oluşan ya da `pending_payment`'tan `confirmed`'a geçen. Owner'a ve randevunun personeline (kullanıcısı varsa) gider.
  - Yeni satış: randevusuz bir sipariş `paid` olduğunda. Yalnızca owner'a gider.
  - Esnafın paneldeki kendi işlemleri bildirim üretmez: randevuyu panelden oluşturan kullanıcının kendisine gitmez.
- **Web Push:** `.env.example`'a `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` (`mailto:` adresi) eklenir. Anahtarlar `php artisan bukla:vapid` ile üretilir ve ekrana yalnızca "eklendi" yazılır, değerler yazdırılmaz.
- Bu fazda **olmayanlar:**
  - Esnafın elle gönderdiği ödeme linki (ödeme linki sayfası gerekir; Faz 7, üyelik tahsilatıyla birlikte).
  - Kısmi paket iadesi (yalnızca hiç seansı kullanılmamış paketler iade edilir).
  - Takvimde sürükle-bırak.
  - E-arşiv fatura (Faz 10).
  - Panellerden birinden çıkışın diğerinden de çıkarması (yol haritası M13): iki paneli aynı kişi kullanmaz (superadmin ayrı hesap). Bu fazda değişmez, ledger'a karar olarak yazılır.

## Review Focus

1. **Personel başkasının müşterisini ya da notunu görür:** Personel, adres çubuğuna başka bir müşterinin ya da randevunun id'sini yazar. 404 almalı; takvimde ve listelerde yalnızca kendi randevuları görünmeli. Testler Task 3 ve 4'te: `shows staff only their own appointments`, `hides other customers and their notes from staff`.
2. **İade sonrası kazanç ve muhasebe:** ₺450'lik siparişin ₺225'i iade edilir. Bu ay kazanç, hesaba geçecek ve ön muhasebe toplamı aynı sonucu vermeli; kayıtlar silinmemeli, eksi kayıt eklenmeli. Testler Task 5 ve 6'da: `counts a partial refund the same everywhere`, `writes minus entries for a refund`.
3. **Ay ve gün sınırı:** Gece 23.30'da (İstanbul) ödenen sipariş UTC'de önceki gündür. "Bugün", "bu ay" ve Excel aralığı kiracının saat diliminde hesaplanmalı. Testler Task 2 ve 6'da: `counts by the tenant's day and month, not UTC`.
4. **Sihirbaz atlatma ve yarıda bırakma:** Esnaf sihirbazın ortasında sayfayı kapatır. Tekrar girince kaldığı adımdan devam etmeli ve aynı hizmeti iki kez oluşturmamalı. Testler Task 7'de: `resumes the wizard without duplicating the service`.
5. **Süresi dolmuş push aboneliği:** Tarayıcı aboneliği iptal edildiğinde push servisi 404 ya da 410 döner. Abonelik silinmeli, diğer aboneliklere gönderim sürmeli, hata yukarı çıkmamalı. Test Task 8'de: `drops an expired subscription and keeps sending to the others`.

---

## Dosya yapısı

```
app/
  Panel/{Visibility,Earnings,TodayOverview}.php
  Accounting/{RecordOrderEntries,MonthlySummary,XlsxExport}.php
  Notifications/{NewAppointment,NewSale}.php + Channels/WebPushChannel.php
  Models/{CustomerNote,LedgerEntry,PushSubscription}.php
  Filament/Esnaf/Pages/{Today,Calendar,Earnings,MonthlyReport,SetupWizard}.php
  Filament/Esnaf/Resources/LedgerEntries/…            # elle gelir/gider
  Filament/Esnaf/Resources/Customers/RelationManagers/{NotesRelationManager,PackagesRelationManager,MessagesRelationManager}.php
  Http/Controllers/{PushSubscriptionController,MonthlyReportPrintController,MonthlyReportExportController}.php
public/sw.js
resources/views/filament/esnaf/{today,calendar,report-print}.blade.php
lang/tr/{panel,accounting}.php
config/accounting.php
```

---

### Task 1: Panel temelleri

**Files:**
- Modify: `resources/css/bukla-panel.css`, `app/Models/Tenant.php`, `app/Filament/Admin/Resources/Tenants/Tables/TenantsTable.php`, `app/Filament/Admin/Resources/Plans/*` (paket değişikliği varsa), `app/Billing/{CompleteSubscription,EnforceSubscriptions}.php`, `app/Filament/Esnaf/Resources/Offers/Schemas/OfferForm.php`, `lang/tr/offers.php`, `composer.json`
- Test: `tests/Feature/PanelBasicsTest.php`

**Interfaces:**
- Produces:
  - `bukla-panel.css`: `@import "tailwindcss/utilities.css" layer(utilities) source(none);` ve `@source "../views/filament";`, `@source "../views/components/bukla";`. `npm run build` çalışır ve panelde `flex`, `gap-*` gibi sınıflar uygulanır.
  - `Tenant::$fillable` içinden `status` ve `plan_code` çıkar (yol haritası M3). Bunları değiştiren yerler yeni metotları kullanır:
    - `Tenant::changePlan(string $code): void`
    - `Tenant::changeStatus(TenantStatus $s): void`
    - Kullanan yerler: superadmin durum eylemleri, `CompleteSubscription`, `EnforceSubscriptions`, plan değiştirme, `RegisterTenant` (varsayılan değerler).
  - Teklif formunda ad alanının etiketi türe göre değişir: "Hizmet adı" / "Paket adı" / "Dosya adı" (Faz 4 ertelenen).
  - `composer.json` `require` bölümüne `chillerlan/php-qrcode` eklenir (kurulu sürüm).

- [x] **Step 1: Write the failing tests**
  - `it('does not let mass assignment change the plan or the status')`: `Tenant::find(...)->update(['plan_code' => 'profesyonel', 'status' => 'suspended'])` hiçbir şeyi değiştirmez; `changePlan`/`changeStatus` değiştirir
  - `it('builds panel utilities from the panel views')`: `public/build/manifest.json`'daki `bukla-panel` CSS dosyası `.flex{` ve `.gap-4{` içerir
  - `it('names the name field by offer type')`
  - Mevcut abonelik ve superadmin testleri yeşil kalır.
- [x] **Step 2:** Run: `npm run build && php artisan test tests/Feature/PanelBasicsTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `npm run build && php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: panel temelleri (panel Tailwind sınıfları, plan/durum yalnızca metotla, tür bazlı ad etiketi)"`

---

### Task 2: Bugün ekranı

**Files:**
- Create: `app/Panel/{Earnings,TodayOverview}.php`, `app/Filament/Esnaf/Pages/Today.php`, `resources/views/filament/esnaf/today.blade.php`, `lang/tr/panel.php`
- Modify: `app/Providers/Filament/EsnafPanelProvider.php` (varsayılan `Dashboard` yerine `Today`)
- Test: `tests/Feature/TodayTest.php`

**Interfaces:**
- Consumes: `Order::awaitingPayout/paidOut/tenantShareMinor`, `WhatsAppConnection`, Task 3'ün `Visibility` sınıfı (bu görevde owner görünümü; personel kapsamı Task 3'te eklenir)
- Produces:
  - `Earnings::thisMonth(Tenant $t, ?CarbonImmutable $now = null): int`, `awaitingPayout(Tenant $t): int`, `paidOut(Tenant $t, ?CarbonImmutable $from = null): int`, `noShowRate(Tenant $t, ?CarbonImmutable $now = null): ?int` (Global Constraints'teki tanımlarla)
  - `TodayOverview::for(Tenant $t, User $u, ?CarbonImmutable $now = null): array{appointments: Collection, recentSales: Collection, todayCount: int}`
  - `Today` sayfası (`/panel/{tenant}`, menüde ilk sırada, adı "Bugün"):
    - Üstte sayfa linki, "Kopyala" düğmesi (Alpine `navigator.clipboard`) ve QR kod. QR, `chillerlan/php-qrcode` ile SVG olarak üretilir; "QR'ı indir" düğmesi aynı SVG'yi indirir.
    - Dört gösterge: bugünkü randevu, bu ay kazanç, hesaba geçecek, gelmeme oranı. Personel yalnızca kendi bugünkü randevu sayısını görür; para göstergeleri owner'a özeldir.
    - Günün akışı: bugünkü randevular, saat sırasıyla; her satırda müşteri, hizmet, personel ve ödeme etiketi. Satıra tıklayınca randevunun düzenleme sayfası açılır.
    - Son satışlar: son 5 ödenmiş sipariş (yalnızca owner).
    - WhatsApp durumu: bağlı / bağlı değil / koptu ve WhatsApp sayfasına link (yalnızca owner).

- [x] **Step 1: Write the failing tests**
  - `it('shows today\'s count, this month\'s earnings, awaiting payout and no-show rate')`: ₺450 tam ödeme (%8 → ₺414) + salonda tamamlanmış ₺200 randevu → bu ay kazanç ₺614; ödenmiş ama onaylanmamış ₺414 hesaba geçecek; 1 gelmedi + 3 tamamlandı → %25
  - `it('counts by the tenant\'s day and month, not UTC')`: 31 Ocak 21.30 UTC (1 Şubat 00.30 İstanbul) ödenen sipariş Şubat'a sayılır
  - `it('shows "—" for the no-show rate without history')`
  - `it('shows the page link with a QR code')`: sayfada `/{slug}` ve `<svg` var
  - `it('hides money from staff')`
  - `it('lists today\'s appointments in time order and the last five sales')`
- [x] **Step 2:** Run: `php artisan test tests/Feature/TodayTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: Bugün ekranı (link + QR, göstergeler, günün akışı, son satışlar, WhatsApp durumu)"`

---

### Task 3: Takvim ve personel görünürlüğü

**Files:**
- Create: `app/Panel/Visibility.php`, `app/Filament/Esnaf/Pages/Calendar.php`, `resources/views/filament/esnaf/calendar.blade.php`
- Modify: `app/Filament/Esnaf/Resources/Appointments/AppointmentResource.php` (`getEloquentQuery`), `app/Filament/Esnaf/Resources/Customers/CustomerResource.php`, `app/Panel/TodayOverview.php`, `lang/tr/panel.php`
- Test: `tests/Feature/CalendarTest.php`

**Interfaces:**
- Produces:
  - `Visibility::appointments(Builder $q, ?User $u = null): Builder`: owner için dokunmaz; staff için `whereIn('staff_member_id', kullanıcının personel id'leri)`. Personel kaydı yoksa hiç satır dönmez.
  - `Visibility::customers(Builder $q, ?User $u = null): Builder`: staff için yalnızca kendi randevusu olan müşteriler.
  - `Visibility::isOwner(?User $u = null): bool`
  - `Calendar` sayfası (`/panel/{tenant}/takvim`):
    - Gün görünümü: sütunlar personel, satırlar 15 dakikalık dilimler. Saat aralığı, o günün en erken açılış ve en geç kapanış saatidir; çalışma saati yoksa 09.00–18.00.
    - Randevu blokları süresi kadar yer kaplar. Rengi duruma göre değişir: onaylı, ödeme bekliyor, tamamlandı, gelmedi.
    - İzin blokları gri görünür.
    - "‹ Önceki gün", "Bugün", "Sonraki gün ›" ve tarih seçici bulunur.
    - Telefonda sütunlar yatay kaydırılır, saat sütunu sabit kalır.
    - Bloğa tıklayınca randevu düzenleme sayfası açılır.
    - Personel yalnızca kendi sütununu görür.
  - Bu kural randevu kaynağı, müşteri kaynağı ve Bugün ekranında uygulanır.

- [x] **Step 1: Write the failing tests**
  - `it('places appointments in their staff column and time rows')`: 10.00–10.30 randevu, `data-start="10:00"` ve `data-rows="2"` işaretleriyle
  - `it('moves between days and shows time off')`
  - `it('shows staff only their own appointments')`: personel kullanıcısı takvimde, randevu listesinde ve Bugün ekranında yalnızca kendi randevusunu görür; başkasının randevu düzenleme adresi 404 döner
  - `it('shows the owner every staff column')`
- [x] **Step 2:** Run: `php artisan test tests/Feature/CalendarTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: takvim (personel sütunları, gün gezinme) ve personelin yalnızca kendi randevularını görmesi"`

---

### Task 4: Müşteri detayı: şifreli notlar, paketler, mesajlar, elle paket

**Files:**
- Create: migration `2026_11_26_000001_create_panel_tables.php` (bu fazın bütün şeması: Task 4, 6, 7, 8), `app/Models/CustomerNote.php`, `app/Filament/Esnaf/Resources/Customers/RelationManagers/{NotesRelationManager,PackagesRelationManager,MessagesRelationManager}.php`
- Modify: `app/Filament/Esnaf/Resources/Customers/CustomerResource.php`, `…/Tables/CustomersTable.php` (gelmedi sayısı sütunu), `app/Models/{Customer,CustomerPackage}.php`, `lang/tr/customers.php`
- Test: `tests/Feature/CustomerDetailTest.php`

**Interfaces:**
- Produces:
  - Migration:
    - `customer_notes` tablosu: `customer_id`, `user_id` (yazan), `body` (text, encrypted cast), `created_at`. Kiracı tablosu, bileşik FK.
    - `customer_packages.order_id` boş olabilir; elle tanımlanan paketlerde boştur. Sütuna `granted_by` (user id, null) eklenir.
    - `ledger_entries` tablosu (Task 6): `occurred_on` (date, kiracı gününde), `type` (`income|expense`), `category`, `amount_minor` (signed bigint), `description` (null), `order_id` (null, bileşik FK), `refund_id` (null), `source` (`auto|manual`). Kısıtlar: `unique(tenant_id, order_id, refund_id, type) WHERE source = 'auto'` ve CHECK `source='manual'` ise `amount_minor > 0`.
    - `tenants.setup_completed_at` (Task 7; mevcut kiracılar için `now()` ile doldurulur, yalnızca yeni kayıtlar sihirbaza girer).
    - `push_subscriptions` tablosu (Task 8): `user_id`, `endpoint` (unique), `public_key`, `auth_token`, `created_at`. Kullanıcıya aittir, kiracı tablosu değildir.
    - `notifications` tablosu (Laravel'in standart tablosu).
  - Müşteri düzenleme sayfasında sekmeler:
    - **Randevular:** mevcut.
    - **Notlar:** yeni not ekle; liste en yeni önde, yazan ve tarih görünür. Düzenleme ve silme yoktur.
    - **Paketler:** ad, kalan/toplam, son tarih, kaynak (satın alma / elle).
    - **Mesajlar:** `customer_messages`; tür, kanal, durum, tarih.
  - "Paket tanımla" eylemi (owner). Esnaf aktif bir paket teklifini seçer ve müşteriye, ödemesi platform dışında alınmış bir bakiye açar: `order_id=null`, `granted_by=user`, `expires_at = now + validity_days`.
  - Müşteri listesine "Gelmedi" sayısı sütunu eklenir.
  - Personel kapsamı (Task 3'teki `Visibility::customers`) notları da kapsar: personel yalnızca kendi müşterisinin notlarını görür ve ekler.

- [x] **Step 1: Write the failing tests**
  - `it('stores notes encrypted and shows them newest first with their author')`: ham sütun düz metni içermez
  - `it('hides other customers and their notes from staff')`: personel başka müşterinin düzenleme sayfasında 404 alır
  - `it('lists the customer\'s packages and messages')`
  - `it('grants a package paid outside the platform')`: `order_id` boş, kalan 5, sonraki randevuda kullanılabilir (`usableFor`)
  - `it('counts no-shows per customer')`
  - `RlsCoverageTest` yeşil kalır.
- [x] **Step 2:** Run: `php artisan test tests/Feature/CustomerDetailTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: müşteri detayı (şifreli notlar, paketler, mesajlar, elle paket tanımlama, gelmedi sayısı)"`

---

### Task 5: Kazançlar

**Files:**
- Create: `app/Filament/Esnaf/Pages/Earnings.php` (tablo sayfası), `lang/tr/earnings.php`
- Modify: `app/Payments/RefundOrder.php` (paket bakiyesini kapatma), `app/Panel/Earnings.php`
- Test: `tests/Feature/EarningsPageTest.php`

**Interfaces:**
- Consumes: Task 2'deki `Earnings`, Faz 3'teki `RefundOrder`
- Produces:
  - Sayfa: **Kazançlar** (`/panel/{tenant}/kazanclar`, yalnızca owner).
    - Üstte dört kutu: bu ay kazanç, hesaba geçecek, aktarıldı (bu ay), aktarıldı (toplam).
    - Sipariş tablosu: tarih, müşteri, teklif, tahsil edilen, kesinti, sana kalan (`tenantShareMinor`), durum, aktarım durumu.
    - Filtreler: ay, durum, aktarım durumu.
  - Tablo eylemi **"İade et"**: yalnızca randevusuz siparişlerde (paket ya da dosya) ve paket ise hiç seansı kullanılmamışsa görünür.
    - Tam iade `RefundOrder` ile yapılır.
    - Paket bakiyesi kapanır (`expires_at = now`), dosya linki zaten iade sonrası 410 döner.
    - Randevulu siparişlerin iadesi randevu iptaliyle yapılmaya devam eder.

- [x] **Step 1: Write the failing tests**
  - `it('lists orders with what the tenant keeps')`
  - `it('counts a partial refund the same everywhere')`: ₺450, ₺225 iade → satırda "sana kalan" ₺207; bu ay kazanç ve Bugün ekranı aynı ₺207
  - `it('refunds an unused package and closes its balance')`
  - `it('does not offer a refund for a used package or an appointment order')`
  - `it('is for owners only')`
- [x] **Step 2:** Run: `php artisan test tests/Feature/EarningsPageTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: Kazançlar (siparişler, kesinti, aktarım, paket/dosya iadesi)"`

---

### Task 6: Ön muhasebe ve aylık rapor (Excel + PDF)

**Files:**
- Create: `config/accounting.php`, `app/Models/LedgerEntry.php` (+ factory), `app/Accounting/{RecordOrderEntries,MonthlySummary,XlsxExport}.php`, `app/Filament/Esnaf/Resources/LedgerEntries/*`, `app/Filament/Esnaf/Pages/MonthlyReport.php`, `app/Http/Controllers/{MonthlyReportExportController,MonthlyReportPrintController}.php`, `resources/views/filament/esnaf/report-print.blade.php`, `lang/tr/accounting.php`
- Modify: `app/Payments/Checkout/CompleteCheckout.php`, `app/Payments/RefundOrder.php` (kayıt düşme), `routes/web.php`
- Test: `tests/Feature/AccountingTest.php`

**Interfaces:**
- Produces:
  - `RecordOrderEntries::paid(Order $o): void` ve `RecordOrderEntries::refunded(Order $o, Refund $r): void`. Tarih, ödeme ya da iade anının kiracı günüdür. İkinci kez çağrılsa da kısıt sayesinde tek kayıt kalır (`insertOrIgnore` mantığı). Siparişin ödendiği ve iadenin kaydedildiği aynı işlem içinde çağrılır.
  - `LedgerEntryResource` (**Gelir ve gider**, yalnızca owner). Elle kayıt alanları: tarih, tür, kategori (türe göre süzülür, otomatik kategoriler hariç), tutar (₺, `DecimalInput`), açıklama. Otomatik kayıtlarda düzenle ve sil eylemleri gizlidir.
  - `MonthlySummary::for(Tenant $t, int $year, int $month): array{income: int, expense: int, net: int, byCategory: array<string, int>, entries: Collection}`
  - `MonthlyReport` sayfası: ay seçici, özet kutuları, kategori tablosu, "Excel indir" ve "Yazdır / PDF" düğmeleri.
  - Rotalar (esnaf paneli kimlik doğrulaması + kiracı bağlamı, yalnızca owner):
    - `GET /panel/{tenant}/rapor/{yil}-{ay}.xlsx` → `XlsxExport::stream(...)`. Dosya adı `bukla-{slug}-{yil}-{ay}.xlsx`.
    - `GET /panel/{tenant}/rapor/{yil}-{ay}/yazdir` → yazdırma stilli HTML: işletme adı, dönem, özet, kategori tablosu ve kayıt listesi. `@media print` ile düğmeler gizlenir.

- [ ] **Step 1: Write the failing tests**
  - `it('records sales and the platform fee when an order is paid, once')`: dönüş + webhook → bir gelir ₺450, bir gider ₺36
  - `it('writes minus entries for a refund')`: ₺225 iade → gelir −₺225, gider −₺18; ay neti ₺207
  - `it('counts by the tenant\'s day and month, not UTC')`
  - `it('lets the owner add manual entries but not edit automatic ones')`
  - `it('exports the month as xlsx with totals')`: openspout `Reader` ile okunur, satır sayısı ve toplam satırı doğrulanır
  - `it('prints the month summary')`: sayfa işletme adını, dönemi ve neti gösterir
  - `it('keeps reports to owners of this tenant')`: personel 403, başka kiracının owner'ı 404
- [ ] **Step 2:** Run: `php artisan test tests/Feature/AccountingTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: ön muhasebe (otomatik satış/kesinti kayıtları, elle gelir-gider, aylık Excel ve PDF rapor)"`

---

### Task 7: İlk kurulum sihirbazı

**Files:**
- Create: `app/Filament/Esnaf/Pages/SetupWizard.php`
- Modify: `app/Filament/Esnaf/Pages/RegisterTenant.php`, `app/Providers/Filament/EsnafPanelProvider.php` (yönlendirme ara katmanı), `app/Tenancy/TenantDefaults.php`, `lang/tr/panel.php`
- Test: `tests/Feature/SetupWizardTest.php`

**Interfaces:**
- Produces:
  - `SetupWizard` sayfası (`/panel/{tenant}/kurulum`, menüde görünmez). Filament `Wizard` bileşeniyle üç adım:
    1. **İlk hizmetin:** ad, süre (varsayılan 30 dk), fiyat. Ödemesizdir ve tüm aktif personele bağlanır. Meslek için önerilen örnek ad, placeholder olarak `Terminology`'den gelir.
    2. **Çalışma saatlerin:** gün seçimi (varsayılan Pzt–Cmt) ve açılış–kapanış saati (varsayılan 09.00–18.00). İlk personelin saatlerinin yerine yazılır.
    3. **Sayfan yayında:** link, kopyala düğmesi, QR (Task 2'deki parça) ve "Panele git".
  - Adım 1 kaydedilince hizmet oluşur ve `wizard_offer_id` oturumda tutulur. Geri dönülürse aynı hizmet güncellenir; ikinci bir hizmet oluşmaz.
  - Son adımda `setup_completed_at = now` yazılır.
  - Yönlendirme: `setup_completed_at` boşken owner'ın açtığı her panel sayfası sihirbaza yönlendirilir. Sihirbazın kendisi, çıkış ve profil sayfası hariçtir. Personel yönlendirilmez.
  - `RegisterTenant` kayıttan sonra doğrudan sihirbaza gider.

- [ ] **Step 1: Write the failing tests**
  - `it('takes a new tenant from registration to a live page in three steps')`: kayıt → sihirbaz → hizmet + saatler → `setup_completed_at` dolu, herkese açık sayfada hizmet "Randevu al" ile görünür
  - `it('resumes the wizard without duplicating the service')`
  - `it('sends the owner back to the wizard until it is finished')`
  - `it('does not stop existing tenants or staff')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/SetupWizardTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: 5 dakikalık ilk kurulum sihirbazı"`

---

### Task 8: Panel ve PWA bildirimleri

**Files:**
- Create: `app/Notifications/{NewAppointment,NewSale}.php`, `app/Notifications/Channels/WebPushChannel.php`, `app/Models/PushSubscription.php`, `app/Http/Controllers/PushSubscriptionController.php`, `public/sw.js`, `resources/views/filament/esnaf/push-toggle.blade.php`, `app/Console/Commands/GenerateVapidKeys.php`
- Modify: `composer.json` (`minishlink/web-push`), `app/Messaging/AppointmentObserver.php` (ya da yeni bir observer; aynı olaylar), `app/Payments/Checkout/FulfilPurchase.php`, `app/Providers/Filament/EsnafPanelProvider.php` (`databaseNotifications()`, polling 30 sn, render hook), `app/Http/Controllers/ManifestController.php` (gerekirse), `routes/web.php`, `.env.example`
- Test: `tests/Feature/PanelNotificationsTest.php`

**Interfaces:**
- Produces:
  - `NewAppointment(int $appointmentId, string $tenantId)` ve `NewSale(string $orderId, string $tenantId)` bildirimleri:
    - Kanallar: `database` ve `WebPushChannel`.
    - `toArray`: Filament `Notification::make()->title()->body()->actions([görüntüle])->getDatabaseMessage()` biçimi.
    - Metinler: "Yeni randevu: Zeynep Kaya, Saç kesimi, 25 Kasım 14.00" ve "Yeni satış: Beslenme Rehberi, ₺250".
    - Kuyrukta çalışır (`ShouldQueue`) ve yalnızca id taşır.
  - Gönderen: randevu olayları için `AppointmentObserver`'a (Faz 5) yeni bir çağrı eklenir: `PanelNotifier::appointmentConfirmed($a)`. Satış için `FulfilPurchase`'tan `PanelNotifier::sale($o)` çağrılır. Alıcılar Global Constraints'teki kurala göredir; işlemi yapan oturumdaki kullanıcı alıcılardan çıkarılır.
  - Web Push:
    - `public/sw.js`: `push` olayında başlık, gövde ve linkle bildirim gösterir; `notificationclick` olayında linki açar.
    - Panelde kullanıcı menüsünde "Bildirimleri aç" düğmesi bulunur. Düğme `Notification.requestPermission`, `serviceWorker.register('/sw.js')` ve `pushManager.subscribe({applicationServerKey: VAPID_PUBLIC_KEY})` çağırır, sonra `POST /panel/push` (CSRF'li, giriş yapmış kullanıcı) ile endpoint ve anahtarları gönderir.
    - `DELETE /panel/push` aboneliği kaldırır.
    - `WebPushChannel` `minishlink/web-push` ile gönderir. Push servisi 404 ya da 410 dönerse abonelik silinir; diğer hatalar loglanır ve diğer aboneliklere devam edilir.
  - `bukla:vapid` komutu anahtarları üretir ve `.env`'ye yazar; değerleri ekrana basmaz.

- [ ] **Step 1: Write the failing tests** (`Notification::fake` ve Web Push için sahte istemci: `WebPushChannel` `WebPush` örneğini container'dan alır, testte sahtesi bağlanır)
  - `it('notifies the owner and the staff member of a new booking, not the person who entered it')`
  - `it('notifies the owner of a sale')`
  - `it('stores the bell notification with a link to the appointment')`
  - `it('saves and removes a push subscription for the signed-in user only')`
  - `it('drops an expired subscription and keeps sending to the others')`
  - `it('serves the service worker from the site root')`: `GET /sw.js` 200 ve `Service-Worker-Allowed: /`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/PanelNotificationsTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: panel içi ve PWA (Web Push) bildirimleri: yeni randevu ve satış"`

---

### Task 9: Faz kapısı

**Files:**
- Modify: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`

- [ ] **Step 1: Tarayıcı denemesi** (yerel, 390 px ve masaüstü, kuyruk işçisi açık). Denenecek akışlar:
  1. Yeni esnaf kaydı → sihirbaz → sayfa yayında; süre ölçülür (hedef 5 dakikanın altı).
  2. Bugün ekranı: göstergeler, QR, kopyala.
  3. Takvim: gün değiştirme; personel hesabıyla yalnızca kendi sütununun görünmesi.
  4. Müşteri detayı: not ekleme, elle paket tanımlama.
  5. Kazançlar ve aylık rapor: Excel'i indir ve aç, yazdırma önizlemesi.
  6. Bildirim izni, randevu alınınca zil ve push bildirimi.
- [ ] **Step 2:** Run: `npm run build && php artisan test` → Expected: tüm testler PASS. Run: `vendor/bin/pint --test` → Expected: temiz.
- [ ] **Step 3:** Dalın tamamı incelenir (kullanıcı istemedikçe ajan açılmadan kendi incelemesi). Bulgular düzeltilir, ertelenen küçükler ledger'a yazılır.
- [ ] **Step 4:** Kutular `[x]` yapılır. `git tag faz-06-tamam`, `PROGRESS.md` güncellenir (Faz 6 tamamlandı, Faz 7 onay bekliyor).
- [ ] **Step 5: Commit** — `git commit -m "docs: faz 6 tamamlandı"`. Ardından **DUR**: kullanıcıya özet verilir ve "devam" beklenir.
