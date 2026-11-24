# Faz 8: KVKK, Yasal ve Güvenlik Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Uyum ve güvenlik kontrol listesi kapanır (spec §3, §12 superadmin, §13 güvenlik, §14):
- Yasal metinler tek bir kayıt defterinden, ülke ve dile göre, sürümlü çıkar. Esnaf kaydında kullanım şartları ve veri işleme sözleşmesi onaylanır. Müşteri, esnaf adına oluşturulan aydınlatma metnini görür.
- Müşteri "Randevularım"dan verilerini indirir ve silinmesini ister. Esnaf talebi onaylar, kişisel bilgiler anonimleşir.
- Superadmin esnafın panelini onun gözünden görür; her şey kayıt altındadır. Siparişler, iadeler, aktarımlar, abonelikler, WhatsApp bağlantıları, işlem geçmişi ve destek talepleri superadmin panelindedir.
- Ödeme bilgisi giren esnaf sahibi için 2FA zorunludur. İstek sınırları ve veri saklama süreleri testle korunur.

**Architecture:**
- Yasal metinler Blade dosyasıdır: `resources/views/legal/{ülke}/{dil}/{anahtar}.blade.php` (ör. `legal/tr/tr/mesafeli-satis`). Sürüm ve başlık `config/legal.php`'dedir. Metin veritabanında düzenlenmez: avukattan gelen değişiklik kodla girer, sürüm artar, git geçmişi kayıttır. Superadmin paneli metinleri örnek veriyle önizler (salt okunur).
- Onaylanan metnin sürümü onayın yanında saklanır (sipariş zaten metnin tam kopyasını saklıyor; esnaf kaydı sürüm + zaman + IP saklar).
- KVKK talebi kiracı tablosudur (`data_requests`). Esnaf veri sorumlusudur, silmeyi o onaylar. Silme gerçek silme değil anonimleştirmedir: tutarlar ve sipariş kayıtları muhasebe için kalır, kişiyi tanıtan alanlar boşalır.
- "Gözünden görüntüleme", `web` guard'ında esnaf sahibi olarak oturum açar; `admin` oturumu yerinde kalır. Oturumda `impersonator_id` durur. Bu sırada değişen her Eloquent kaydı işlem geçmişine yazılır (alan adları, değerler değil).
- 2FA zorunluluğu Filament'in kendi `EnsureMultiFactorAuthenticationIsEnabled` ara katmanının yerine geçen bir alt sınıfla, kişiye göre uygulanır.

**Tech Stack:** Laravel 13, PostgreSQL 17, Filament 5, Livewire 4 + Alpine, Pest 4. Yeni paket yok.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§3 yasal ve KVKK kısıtları, §7 adım 4, §12 superadmin paneli, §13 güvenlik, §14 KVKK uygulaması, §17 yasal riskler)

## Global Constraints

- Faz 1–7'nin tüm kısıtları geçerli:
  - Para kuruş cinsinden `int`; zamanlar UTC'dir ve kiracının saat diliminde gösterilir.
  - Metinler `lang/tr`'de "sen" diliyle yazılır. Renkler `tokens.css`'ten gelir. Panel görünümlerindeki Tailwind sınıfları yalnızca `resources/views/filament` altında yazılır.
  - Kiracı tablolarında `tenant_id` + `Rls::enable` + `BelongsToTenant` + bileşik FK kuralları geçerlidir (`RlsCoverageTest`).
  - Kuyruk işleri yalnızca id taşır ve `CurrentTenant::run()` içinde çalışır.
  - Superadmin paneli RLS'yi atlayarak çalışır (`BypassRls`); kiracı tablolarında `withoutGlobalScope(TenantScope::class)` açıkça yazılır (`TenantsTable::connections()` gibi).
  - Gizli anahtarlar hiçbir ekranda, logda ya da işlem geçmişinde gösterilmez.
- **Yasal metinler [spec §3, §14; kullanıcı işi: avukat]:**
  - Bütün metinler **TASLAK**tır. Her metnin başında görünür bir "Taslak, avukat kontrolünden geçmedi" satırı durur (`config('legal.draft') = true` iken). Avukat onayı Faz 9'dan önce kullanıcının işidir.
  - Anahtarlar ve kapsam (`config/legal.php` → `documents`):
    - Platform metinleri (`/yasal/{anahtar}`): `kullanim-sartlari`, `aydinlatma` (platformun kendi aydınlatma metni), `veri-isleme` (esnaf ↔ platform veri işleme sözleşmesi), `cerez`.
    - Esnaf adına metinler: `musteri-aydinlatma` (`/{slug}/kvkk`, alt alan adında ve kendi alan adında `/kvkk`), `mesafeli-satis`, `on-bilgilendirme`.
  - Sürüm biçimi `YYYY-MM-DD` (ilk sürüm `2026-11-24`). `payments.consent_version` kaldırılır; sipariş `consent_version` değeri `mesafeli-satis` ve `on-bilgilendirme` sürümlerinin birleşimidir: `"{mesafeli}+{on}"`.
  - Ülke/dil bulunamazsa `TR`/`tr`'ye düşülür. Şimdilik yalnızca `tr/tr` var.
  - Roller [spec §14]: esnaf veri sorumlusu, platform veri işleyen. Yurt dışı aktarım (Hetzner, Almanya/Finlandiya) aydınlatma metinlerinde yazılır.
- **Çerez [kullanıcı kararı 2026-11-24]:** Tercih penceresi yok, çünkü izleme çerezi yok. Herkese açık sayfalar yalnızca izin listesindeki çerezleri koyar: `config('legal.cookies')` = oturum çerezi (`config('session.cookie')`), `XSRF-TOKEN`, telefon hatırlama çerezi (`PhoneVerification::COOKIE`). Çerez politikası bu listeyi ve sürelerini anlatır. İleride izleme eklenirse tercih penceresi o işle gelir.
- **KVKK talepleri [spec §14; kullanıcı kararı 2026-11-24: esnaf onaylar]:**
  - `data_requests`: `tenant_id`, `customer_id`, `type` (`erase`), `status` (`open` | `done` | `rejected`), `reject_reason` (nullable), `requested_at`, `resolved_at`, `resolved_by` (users, nullable). Erişim talebi kayıt açmaz: doğrulanmış telefona veri anında indirilir.
  - Yasal süre 30 gün: `config('legal.request_days') = 30`. Süresi geçen açık talepler superadmin'de görünür.
  - Anonimleştirme: müşteri adı `__('kvkk.erased_name')` ("Silinmiş müşteri"), telefon `silindi-{id}`, e-posta `null`; `appointments.booked_name` `null`; müşteri notları ve müşteri mesajları silinir; siparişlerde `consent_ip` `null`. Tutarlar, sipariş ve muhasebe kayıtları kalır.
  - Gelecekte `confirmed` ya da `pending_payment` randevusu, ya da kalan seansı olan geçerli paketi/üyeliği varsa anonimleştirme yapılmaz; esnafa sebebi söylenir.
- **Gözünden görüntüleme [spec §12; kullanıcı kararı 2026-11-24: tam erişim, kayıtlı]:**
  - Yalnızca superadmin başlatır. Görüntülenen kişi kiracının en eski sahibidir (`role = owner`, en küçük `memberships.id`).
  - İşlem geçmişi: başlangıç `impersonation.started`, bitiş `impersonation.ended`, arada her oluşturma/güncelleme/silme `impersonation.change` (`meta`: `model` sınıfı, `id`, değişen alan adları; değer yok). `actor_id` superadmin'dir.
  - Esnaf panelinin üstünde şerit: "{ad} olarak görüntülüyorsun · Çık". Çıkış `web` oturumunu kapatır, `admin` oturumu açık kalır ve superadmin esnaf listesine döner.
  - Görüntüleme sırasında 2FA istenmez (superadmin zaten 2FA ile girdi) ve panel bildirimi (push) aboneliği kaydedilmez.
- **2FA [spec §13; kullanıcı kararı 2026-11-24]:** Superadmin'de zaten zorunlu. Esnaf panelinde, sahibi olduğu herhangi bir kiracıda `payout_profiles` ya da `tenant_payment_accounts` kaydı bulunan kullanıcı 2FA kurmadan panele giremez. "Ödeme alma" ve "Kendi ödeme hesabın" sayfaları da sahip 2FA kurmadan açılmaz. Personel (owner olmayan) için zorunlu değildir.
- **İstek sınırları [spec §13]:** Livewire ve Filament dışındaki her `POST`/`PUT`/`PATCH`/`DELETE` rotasında `throttle` bulunur (koruma testi). Filament giriş, kayıt ve parola sıfırlamada kendi sınırını kullanır (dakikada 5). Veri indirme ve silme talebi telefon başına saatte 5 ile sınırlıdır.
- **Veri saklama [spec §14]:** `customer_messages` 24 ay, `notifications` 12 ay, `audit_logs` silinmez. Laravel `Prunable` + günlük `model:prune`.
- **İşlem geçmişi salt-ekleme (Faz 1 M12):** `audit_logs` satırı veritabanında güncellenemez ve silinemez. Tek istisna: kullanıcı silinince `actor_id`'nin `null` olması (mevcut `nullOnDelete`).
- **Üyelik iadesi (Faz 7 devri):** Henüz başlamamış (`starts_at > now`) ve hiç seansı kullanılmamış üyelik dönemi Kazançlar'dan iade edilebilir. Başlamış dönem iade edilmez.
- Bu fazda **olmayanlar:**
  - Çerez tercih penceresi (izleme yok).
  - Yasal metinlerin panelden düzenlenmesi; "Diller ve çeviriler" ekranı (Faz 10, EN ile).
  - Google Takvim'de kalan geçmiş etkinliklerin anonimleştirilmesi (personelin kendi takvimi; kontrol listesinde not).
  - E-arşiv fatura, ETBİS kaydı (kullanıcı ve avukat işi).

## Review Focus

1. **Gözünden görüntülemenin oturumları karıştırması:** Superadmin esnaf olarak bakar, "Çık"a basar. Esnafın oturumu kapanmalı, superadmin oturumu sürmeli; normal bir esnaf `impersonator_id` olmadan başlatma adresine gidemez. Test Task 6'da: `only a superadmin can start viewing as the owner`, `ending the view logs the owner out and keeps the admin session`.
2. **Silme talebinin yanlış müşteriyi etkilemesi:** Aynı telefonla iki kiracıda müşteri var; birinde silme onaylanır. Yalnızca o kiracının müşterisi anonimleşmeli, siparişin tutarları kalmalı. Test Task 4'te: `anonymizes only this tenant's customer and keeps order amounts`.
3. **Veri indirmenin başka kiracıyı içermesi:** Doğrulanmış telefonla indirilen dosyada başka esnafın randevuları olmamalı. Test Task 4'te: `exports only this tenant's records for the customer`.
4. **2FA zorunluluğunun yanlış kişiyi kilitlemesi:** Personel 2FA'sız girebilmeli; ödeme bilgisi olan sahip 2FA kurmadan giremez; ödeme bilgisi olmayan yeni sahip kurulumunu 5 dakikada bitirebilir. Test Task 10'da: `requires 2FA for an owner with payout details but not for staff or a new owner`.
5. **İşlem geçmişi kuralının kullanıcı silmeyi kırması:** Satır güncellenip silinemez, ama işlem geçmişinde adı geçen bir kullanıcı silinebilir. Test Task 1'de: `blocks updating or deleting audit rows but still lets a user be deleted`.

---

### Task 1: Faz 1 güvenlik borçları (M12, M2)

**Files:**
- Create: `database/migrations/2026_11_29_000001_harden_audit_logs.php`
- Modify: `app/Tenancy/CurrentTenant.php`, `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/HardeningTest.php` (mevcut dosyaya ekle)

**Interfaces:**
- Produces: `CurrentTenant::resync(): void` — PHP'deki kiracı ve `Rls::isBypassed()` durumunu PostgreSQL ayarlarına yeniden yazar.

- [x] **Step 1: Testleri yaz**
  - `blocks updating or deleting audit rows but still lets a user be deleted`: `AuditLog` oluştur; `DB::table('audit_logs')->update(['action' => 'x'])` ve `->delete()` `QueryException` atar; satırın `actor_id`'si olan kullanıcı silinince satır kalır ve `actor_id` `null` olur.
  - `restores the tenant setting after a rolled back transaction`: `CurrentTenant::set($a)`; `DB::transaction` içinde `set($b)` ve istisna. Geri almadan sonra `select current_setting('app.tenant_id')` PHP durumuyla aynıdır (`CurrentTenant::id()`, yani `$b`). Aynısı bypass için: işlem içinde `Rls::setBypass(true)` + geri alma → veritabanı ayarı `Rls::isBypassed()` ile aynı.
- [x] **Step 2: Çalıştır, kırmızı gör** — `php artisan test --filter=HardeningTest`
- [x] **Step 3: Göç** — `BEFORE UPDATE OR DELETE` tetikleyicisi: `DELETE` her zaman hata; `UPDATE` yalnızca `NEW` ile `OLD` arasında `actor_id` dışında fark yoksa ve `NEW.actor_id IS NULL` ise geçer. Hata mesajı `audit_logs_append_only`. `down()` tetikleyiciyi ve fonksiyonu kaldırır.
- [x] **Step 4: `resync()`** — `AppServiceProvider::boot` içinde `Event::listen(TransactionRolledBack::class, fn () => app(CurrentTenant::class)->resync())`. `resync` `writeSetting($this->id() ?? '')` ve `Rls::setBypass(Rls::isBypassed())` çağırır; yalnızca işlem derinliği 0'a inince yazar (`DB::transactionLevel() === 0`), çünkü iç savepoint geri alması dış işlemin ayarını bozmaz.
- [x] **Step 5: Yeşil gör, tüm takım** — `php artisan test`
- [x] **Step 6: Commit** — `fix: audit_logs salt-ekleme ve rollback sonrası kiracı ayarı (M12, M2)`

### Task 2: Yasal metin kayıt defteri ve herkese açık yasal sayfalar

**Files:**
- Create: `config/legal.php`, `app/Legal/LegalDocuments.php`, `app/Http/Controllers/LegalPageController.php`, `resources/views/legal/page.blade.php`, `resources/views/legal/tr/tr/{kullanim-sartlari,aydinlatma,veri-isleme,cerez,musteri-aydinlatma}.blade.php`, `lang/tr/legal.php`
- Move: `resources/views/legal/tr/{mesafeli-satis,on-bilgilendirme}.blade.php` → `resources/views/legal/tr/tr/`
- Modify: `routes/web.php`, `app/Http/Controllers/PublicPageController.php`, `resources/views/public/page.blade.php` (altbilgi), `resources/views/public/my-bookings.blade.php` (altbilgi), `resources/views/livewire/booking-sheet.blade.php` (bilgi adımı), `app/Tenancy/SlugGenerator.php` (`yasal` ayrılmış kelime), `app/Payments/Checkout/ConsentDocuments.php` (yeni görünüm yolu)
- Test: `tests/Feature/LegalPagesTest.php`

**Interfaces:**
- Produces:
  - `LegalDocuments::render(string $key, array $data, string $country = 'TR', string $locale = 'tr'): string` — düz metin; taslaksa ilk satır `__('legal.draft_banner')`. Bilinmeyen anahtar `InvalidArgumentException`.
  - `LegalDocuments::version(string $key): string`, `LegalDocuments::title(string $key): string`, `LegalDocuments::keys(): list<string>`.
  - `LegalDocuments::tenantData(Tenant $tenant): array` — esnaf adına metinlerin ortak verisi (`seller` dizisi, `platform`, `slug`). `ConsentDocuments`'taki satıcı bilgisi buraya taşınır, `ConsentDocuments` bunu kullanır.
  - Rotalar: `legal.show` (`/yasal/{key}`, yalnızca platform anahtarları), `public.kvkk` (`/{slug}/kvkk`), `public.sub.kvkk`, `public.custom.kvkk`.

- [x] **Step 1: Testleri yaz** (`LegalPagesTest`)
  - `shows every platform document with its version`: her platform anahtarı için `get(route('legal.show', $key))` 200, başlık ve `config('legal.documents.{key}.version')` görünür; `legal.show` esnaf anahtarına (`mesafeli-satis`) 404.
  - `fills the customer notice with the tenant's details`: `/{slug}/kvkk` 200, esnafın adı ve "veri sorumlusu" geçer; askıdaki kiracıda 404.
  - `marks drafts`: `config(['legal.draft' => true])` iken metin `__('legal.draft_banner')` ile başlar, `false` iken başlamaz.
  - `falls back to TR/tr`: `render('aydinlatma', [], 'DE', 'de')` `render('aydinlatma', [])` ile aynı.
  - `links the notices from public pages`: bio sayfası ve Randevularım altbilgisinde `public.kvkk` ve `legal.show cerez` linkleri; randevu penceresinin bilgi adımında `public.kvkk` linki (ödemesiz randevuda da).
  - `sets only allowed cookies on public pages`: bio, mağaza, Randevularım (telefon doğrulamasıyla) yanıtlarındaki `Set-Cookie` adları `config('legal.cookies')` içinde.
- [x] **Step 2: Kırmızı gör** — `php artisan test --filter=LegalPagesTest`
- [x] **Step 3: `config/legal.php` + `LegalDocuments`** — `documents` her anahtar için `version`, `scope` (`platform` | `tenant`). Görünüm yolu `legal.{strtolower(country)}.{locale}.{key}`, `view()->exists` ile düşüş. Başlıklar `lang/tr/legal.php`'de.
- [x] **Step 4: Metinleri yaz** — Mevcut iki metin gibi düz metin, `{!! !!}` ile (açıklaması dosya başında; çıktı her zaman `{{ }}` ile kaçışlı gösterilir). İçerik: aydınlatma metinlerinde veri sorumlusu, işlenen veriler (ad, telefon, e-posta, randevu ve ödeme kayıtları, danışan notları), amaç, hukuki sebep, aktarım (iyzico, Meta WhatsApp, Hetzner yurt dışı sunucu, Google Takvim bağlıysa), saklama süreleri (`config('legal')`'dan), KVKK m.11 hakları ve başvuru yolu ("Randevularım" ya da esnafla iletişim). `veri-isleme`'de esnaf veri sorumlusu, platform veri işleyen. `kullanim-sartlari`'nda satıcının vergi sorumluluğu (spec §3). `cerez`'de `config('legal.cookies')` listesi ve süreleri.
- [x] **Step 5: Rotalar ve görünüm** — `legal.page` görünümü marka bileşenleriyle, metin `whitespace-pre-wrap` ve `{{ }}`. Altbilgi linkleri ve bilgi adımındaki tek satır (`__('booking.privacy_note', ['link' => …])`).
- [x] **Step 6: Yeşil gör, tüm takım** — `php artisan test`
- [x] **Step 7: Commit** — `feat: yasal metin kayıt defteri, aydınlatma ve çerez sayfaları`

### Task 3: Onaylar — esnaf kaydı, satış metinleri, üyelik iadesi

**Files:**
- Create: `database/migrations/2026_11_29_000002_add_terms_acceptance_to_users.php`
- Modify: `app/Filament/Esnaf/Pages/Auth/Register.php`, `app/Models/User.php`, `app/Payments/Checkout/ConsentDocuments.php`, `app/Payments/Checkout/StartCheckout.php`, `config/payments.php` (`consent_version` silinir), `resources/views/legal/tr/tr/{mesafeli-satis,on-bilgilendirme}.blade.php`, `app/Filament/Esnaf/Pages/Earnings.php`, `lang/tr/*.php`
- Test: `tests/Feature/TenantRegistrationTest.php`, `tests/Feature/CompleteCheckoutTest.php` ya da `PaidOfferTest.php`, `tests/Feature/MembershipTest.php`, `tests/Feature/EarningsPageTest.php`

**Interfaces:**
- Consumes: `LegalDocuments::render/version/tenantData` (Task 2).
- Produces: `users.terms_version` (string, nullable), `users.terms_accepted_at` (timestamp, nullable), `users.terms_ip` (string 45, nullable). `ConsentDocuments::version(): string` → `"{mesafeli}+{on}"`.

- [x] **Step 1: Testleri yaz**
  - `requires accepting the terms to register`: kutu işaretsiz kayıt hata verir; işaretli kayıtta `terms_version === LegalDocuments::version('kullanim-sartlari').'+'.LegalDocuments::version('veri-isleme')`, `terms_accepted_at` dolu. Kutunun etiketinde `legal.show` linkleri (kullanım şartları, veri işleme sözleşmesi, aydınlatma).
  - `stores the registry version on the order`: ödeme başlatılınca `orders.consent_version === app(ConsentDocuments::class)->version()`.
  - `keeps the consent text stored on an old order after the version changes`: sipariş oluştur, `config(['legal.documents.mesafeli-satis.version' => '2099-01-01'])`, siparişin `consent_text` ve `consent_version` değişmez.
  - `describes membership renewal in the agreement`: üyelik teklifinin metni "Üyelik bir takvim ayı geçerlidir ve kendiliğinden yenilenmez." cümlesini ve yenileme linki cümlesini içerir; paket metni seans sayısını ve geçerlilik gününü içerir.
  - `refunds a membership period that has not started`: `starts_at` yarın, `sessions_used = 0` → Kazançlar'da "İade et" görünür, iade sonrası dönem kullanılamaz (`usableFor` boş). Başlamış dönemde düğme yok.
- [x] **Step 2: Kırmızı gör**
- [x] **Step 3: Göç + kayıt formu** — `Register::form`'a zorunlu `Checkbox::make('terms')` (etiket HTML linkli, `->accepted()`); `handleRegistration` üç alanı yazar, IP `request()->ip()`.
- [x] **Step 4: Satış metinleri** — `ConsentDocuments` görünümleri `LegalDocuments::render` ile alır, `StartCheckout` sürümü `ConsentDocuments::version()`'dan yazar. Metinlerde `kind === 'membership'` dalı: dönem bir takvim ayı, kendiliğinden yenilenmez, bitişten 3 gün önce yenileme linki gelir, başlamamış dönem iade edilebilir, başlamış dönem iade edilmez.
- [x] **Step 5: Üyelik iadesi** — `Earnings::refundable` içinde `OfferType::Membership` dalı: dönem `starts_at > now()` ve `sessions_used = 0`. `refundPackageOrder` aynı kilitle çalışır, kilitten sonra `starts_at > now()` yeniden denetlenir.
- [x] **Step 6: Yeşil gör, tüm takım**
- [x] **Step 7: Commit** — `feat: kayıtta sözleşme onayı, sürümlü satış metinleri, başlamamış üyelik iadesi`

### Task 4: Müşteri verisinin indirilmesi ve anonimleştirilmesi (alan katmanı)

**Files:**
- Create: `app/Customers/Privacy/ExportCustomerData.php`, `app/Customers/Privacy/AnonymizeCustomer.php`, `app/Customers/Privacy/CustomerHasOpenItems.php`, `app/Models/DataRequest.php`, `database/migrations/2026_11_29_000003_create_data_requests_table.php`, `lang/tr/kvkk.php`
- Modify: `app/Models/Customer.php` (`dataRequests()`), `app/Models/CustomerMessage.php` (`Prunable`)
- Test: `tests/Feature/CustomerPrivacyTest.php`

**Interfaces:**
- Produces:
  - `ExportCustomerData::handle(Customer $customer): array` — anahtarlar: `customer` (`name`, `phone`, `email`, `created_at`), `appointments` (`starts_at` kiracı saatinde, `service`, `staff`, `status`), `orders` (`paid_at`, `offer`, `amount` biçimli, `status`, `refunded`), `packages` (`offer`, `sessions_total`, `sessions_used`, `starts_at`, `expires_at`), `messages` (`kind`, `sent_at`), `notes_count` (int; not metni verilmez, `kvkk.export.notes_hint` açıklaması eklenir). Kiracı bağlamında çalışır.
  - `AnonymizeCustomer::handle(Customer $customer, ?User $by): void` — Global Constraints'teki alanları tek işlemde değiştirir; açık kalem varsa `CustomerHasOpenItems` atar (`reasons(): list<string>` → `future_appointments`, `active_package`). Talep varsa `status = done`, `resolved_at`, `resolved_by` yazar. `AuditLogger::log('customer.erased', $customer)`.
  - `DataRequest` modeli (`BelongsToTenant`, `Rls::enable`, bileşik FK `(tenant_id, customer_id)`), `DataRequest::isOverdue(): bool` (`open` ve `requested_at` + `config('legal.request_days')` geçmiş), `scopeOverdue`.

- [x] **Step 1: Testleri yaz** (`CustomerPrivacyTest`)
  - `exports only this tenant's records for the customer`: aynı telefon iki kiracıda; A'nın dışa aktarımında B'nin randevusu yok; not metni yok, `notes_count` doğru.
  - `anonymizes only this tenant's customer and keeps order amounts`: A'da anonimleştir → ad "Silinmiş müşteri", telefon `silindi-{id}`, e-posta null, not ve mesaj yok, `booked_name` null, sipariş `amount_minor` ve muhasebe kayıtları aynı, `consent_ip` null; B'deki müşteri değişmedi.
  - `refuses while the customer has a future appointment or sessions left`: gelecek `confirmed` randevu → `CustomerHasOpenItems` ve `reasons()` `['future_appointments']`; hiçbir alan değişmedi. Kalan seanslı geçerli paket → `['active_package']`.
  - `lets the same phone book again after erasure`: anonimleştirmeden sonra `Customer::remember` aynı telefonla yeni kayıt açar.
  - `marks the request done`: açık `DataRequest` anonimleştirmeyle `done` olur; `isOverdue()` 31. günde `true`, 29. günde `false`.
  - `prunes old messages and notifications`: 25 aylık mesaj `model:prune` ile silinir, 23 aylık kalır; 13 aylık bildirim zamanlanmış temizlikle silinir, 11 aylık kalır.
- [x] **Step 2: Kırmızı gör** — `php artisan test --filter=CustomerPrivacyTest`
- [x] **Step 3: Göç** — `data_requests` + `type`/`status` değer CHECK'leri (mevcut `{table}_{column}_values` düzeni) + `Rls::enable`. `RlsCoverageTest` yeşil kalmalı.
- [x] **Step 4: İki servis ve model** — `AnonymizeCustomer` müşteri satırını `lockForUpdate` ile kilitler, açık kalemleri kilitten sonra sayar. Silme: `customer_notes` ve `customer_messages` için `->delete()` (tetikleyici yok).
- [x] **Step 5: `Prunable`** — `CustomerMessage::prunable()` 24 ay; `routes/console.php`'de `Schedule::command('model:prune')->daily()`. Bildirimler için `model:prune --model` yerine `notifications` tablosunu 12 aydan eski satırlardan temizleyen tek satırlık zamanlanmış kapanış (`DB::table('notifications')->where('created_at', '<', now()->subMonths(12))->delete()`).
- [x] **Step 6: Yeşil gör, tüm takım**
- [x] **Step 7: Commit** — `feat: müşteri verisi dışa aktarma, anonimleştirme, KVKK talep kaydı`

### Task 5: KVKK talepleri — Randevularım, esnaf paneli, superadmin

**Files:**
- Create: `app/Filament/Esnaf/Resources/DataRequests/` (`DataRequestResource`, `Pages/ListDataRequests.php`), `app/Notifications/NewDataRequest.php`, `app/Filament/Admin/Resources/DataRequests/` (salt okunur liste)
- Modify: `app/Livewire/MyBookings.php`, `resources/views/livewire/my-bookings.blade.php`, `app/Panel/PanelNotifier.php` (`dataRequested(DataRequest)`), `app/Filament/Esnaf/Resources/Customers/Pages/EditCustomer.php` ("Müşteriyi sil (KVKK)" eylemi), `lang/tr/kvkk.php`
- Test: `tests/Feature/MyBookingsTest.php`, `tests/Feature/DataRequestPanelTest.php`

**Interfaces:**
- Consumes: `ExportCustomerData`, `AnonymizeCustomer`, `CustomerHasOpenItems`, `DataRequest` (Task 4).
- Produces: `MyBookings::downloadData(): StreamedResponse` (JSON, dosya adı `verilerim-{slug}.json`), `MyBookings::requestErasure(): void`, `PanelNotifier::dataRequested(DataRequest $request): void` (sahiplere).

- [ ] **Step 1: Testleri yaz**
  - `MyBookingsTest`: `downloads the verified customer's data` (doğrulanmamış telefonda eylem reddedilir; doğrulanmışta indirilen JSON `ExportCustomerData` çıktısı); `asks for erasure once` (iki kez basınca tek açık talep, ikincisinde "Talebin alındı" durumu; sahibe `NewDataRequest` bildirimi); `limits privacy actions per phone` (6. deneme saatte 5 sınırına takılır).
  - `DataRequestPanelTest`: `lets the owner erase a requested customer` (eylem → müşteri anonim, talep `done`); `explains why erasure is refused` (gelecek randevuda uyarı bildirimi, talep `open` kalır); `lets the owner reject with a reason` (`rejected`, `reject_reason` dolu); `hides data requests from staff` (personel kaynağı görmez, `Visibility::isOwner()`); `shows overdue requests to the superadmin` (admin listesinde süresi geçen talep, "Süresi geçti" filtresi, başka kiracınınkiler dahil).
  - `CustomerDetailTest`'e: `erases a customer from the detail page` (talep olmadan, doğrudan; aynı açık kalem kuralı).
- [ ] **Step 2: Kırmızı gör**
- [ ] **Step 3: Randevularım** — Sayfanın altında "Verilerin" bölümü: "Verilerimi indir" ve "Verilerimin silinmesini iste" (onay penceresiyle, metin `kvkk.erase_confirm`: esnafın 30 gün içinde yanıtlayacağı). Sınır `RateLimiter` anahtarı `kvkk:{tenant}:{phone}`, saatte 5.
- [ ] **Step 4: Esnaf kaynağı** — Liste: müşteri, talep tarihi, son gün (`requested_at + 30 gün`, geçtiyse kırmızı), durum. Eylemler: "Verileri sil" (onaylı, `AnonymizeCustomer`; `CustomerHasOpenItems` → `kvkk.open_items.{reason}` uyarıları), "Reddet" (zorunlu sebep). Gezinme rozeti: açık talep sayısı. Yalnızca sahip görür.
- [ ] **Step 5: Superadmin listesi** — Kiracı, müşteri id (ad değil), talep tarihi, durum; filtre "Süresi geçti" (`scopeOverdue`). Eylem yok.
- [ ] **Step 6: Yeşil gör, tüm takım**
- [ ] **Step 7: Commit** — `feat: Randevularım'dan veri indirme ve silme talebi, esnaf ve superadmin ekranları`

### Task 6: Esnafın gözünden görüntüleme

**Files:**
- Create: `app/Auth/Impersonation.php`, `app/Http/Middleware/RecordImpersonatedChanges.php`, `resources/views/filament/esnaf/impersonation-banner.blade.php`
- Modify: `app/Filament/Admin/Resources/Tenants/Tables/TenantsTable.php` (eylem), `app/Providers/Filament/EsnafPanelProvider.php` (şerit, ara katman), `routes/web.php`, `app/Http/Controllers/PushSubscriptionController.php` (görüntülemede kayıt yok), `lang/tr/admin.php`
- Test: `tests/Feature/ImpersonationTest.php`

**Interfaces:**
- Produces:
  - `Impersonation::start(User $admin, Tenant $tenant): User` (sahip kullanıcıyı döner), `Impersonation::stop(): void`, `Impersonation::active(): bool`, `Impersonation::impersonatorId(): ?int`. Oturum anahtarı `impersonator_id`.
  - Başlatma ayrı rota değildir: superadmin esnaf listesindeki Filament eylemi `Impersonation::start` çağırıp esnaf paneline yönlendirir (admin paneli zaten superadmin + 2FA ister). Bitiş rotası: `impersonation.stop` (`POST /panel/gozunden-cik`, `auth` + `throttle:10,1`).

- [ ] **Step 1: Testleri yaz** (`ImpersonationTest`)
  - `only a superadmin can start viewing as the owner`: superadmin eylemi çalıştırır → esnaf paneline yönlenir, `auth('web')->id()` en eski sahip, `impersonation.started` kaydı (`actor_id` superadmin, konu kiracı). Superadmin olmayan kullanıcı admin paneline (dolayısıyla eyleme) giremez; `Impersonation::start` superadmin olmayan `$admin` ile `AuthorizationException` atar.
  - `ending the view logs the owner out and keeps the admin session`: `impersonation.stop` → `auth('web')->guest()`, `auth('admin')->check()`, oturumda `impersonator_id` yok, `impersonation.ended` kaydı, superadmin esnaf listesine yönlenir.
  - `records changes made while viewing`: görüntülemede teklif adı değiştir → `impersonation.change` kaydı, `meta.model` `Offer`, `meta.fields` `['name']`, değer yok. Görüntüleme dışındaki değişiklik kayıt açmaz.
  - `shows the banner while viewing`: panel sayfasında şerit metni ve "Çık" düğmesi; görüntüleme dışında şerit yok. (2FA'nın görüntülemede sorulmaması Task 10'da denenir.)
  - `does not register push while viewing`: `push.store` görüntülemede 204 döner ama `push_subscriptions` boş kalır.
- [ ] **Step 2: Kırmızı gör**
- [ ] **Step 3: `Impersonation` + rotalar** — `start`: `Auth::guard('web')->login($owner)`, `session()->put('impersonator_id', $admin->id)`, oturum kimliği yenilenmez (admin oturumu aynı çerezde). `stop`: `Auth::guard('web')->logout()` yalnızca `web` guard'ı için, `session()->forget('impersonator_id')`; `invalidate()` çağrılmaz (admin oturumunu düşürür).
- [ ] **Step 4: Değişiklik kaydı** — `RecordImpersonatedChanges` esnaf panelinin `authMiddleware` listesine (`isPersistent: true`, Livewire çağrıları da geçer) eklenir; `Impersonation::active()` ise istek boyunca `Event::listen(['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'])` ile `AuditLog` dışındaki modelleri kaydeder (`getChanges()` anahtarları, `updated_at` hariç). `AuditLogger::log` `actor_id`'yi `impersonatorId() ?? auth()->id()` yapar.
- [ ] **Step 5: Şerit ve eylem** — `PanelsRenderHook::BODY_START` ile şerit (`form` POST "Çık"). Superadmin esnaf listesinde "Gözünden bak" eylemi (onaylı, aktif kiracılarda).
- [ ] **Step 6: Yeşil gör, tüm takım**
- [ ] **Step 7: Commit** — `feat: superadmin esnafın gözünden görüntüleme, kayıtlı`

### Task 7: Superadmin — ödemeler, iadeler, aktarımlar, abonelikler

**Files:**
- Create: `app/Filament/Admin/Resources/Orders/` (`OrderResource`, `Pages/ListOrders.php`, `Tables/OrdersTable.php`), `app/Filament/Admin/Resources/Refunds/`, `app/Filament/Admin/Resources/Subscriptions/`
- Modify: `lang/tr/admin.php`
- Test: `tests/Feature/AdminPaymentsTest.php`

**Interfaces:**
- Consumes: mevcut `Order`, `Refund`, `Subscription` modelleri; `Money::of(...)->format('tr')`.
- Produces: salt okunur üç kaynak (oluşturma, düzenleme, silme yok; `canCreate()` false).

- [ ] **Step 1: Testleri yaz** (`AdminPaymentsTest`)
  - `lists orders across tenants`: iki kiracının siparişleri görünür; sütunlar kiracı, teklif, tutar, kesinti, esnafa geçen, durum, aktarım durumu, hesap (`platform`/`own`), ödeme zamanı. Filtreler: kiracı, durum, aktarım durumu (`awaiting` = `Order::awaitingPayout`, `paid_out`), ay.
  - `lists refunds and subscriptions`: iade listesinde kiracı, sipariş, tutar, iade edilen kesinti, sebep, zaman; abonelik listesinde kiracı, plan, durum, dönem sonu.
  - `hides customer contact details`: sipariş listesinde müşteri telefonu ve e-postası yok (veri işleyen olarak gerekmez).
  - `is read only`: oluşturma/düzenleme adresleri 404 ya da 403.
  - `stays out of reach of tenants`: esnaf `web` oturumu `/admin/orders`'a giremez.
- [ ] **Step 2: Kırmızı gör**
- [ ] **Step 3: Kaynaklar** — Sorgular `withoutGlobalScope(TenantScope::class)` ile, `with('tenant', 'offer')` (satır başına sorgu yok). Gezinme grubu `admin.nav.payments`.
- [ ] **Step 4: Yeşil gör, tüm takım**
- [ ] **Step 5: Commit** — `feat: superadmin siparişler, iadeler, aktarımlar ve abonelikler`

### Task 8: Superadmin — WhatsApp bağlantıları, işlem geçmişi, yasal metinler

**Files:**
- Create: `app/Filament/Admin/Resources/WhatsAppConnections/`, `app/Filament/Admin/Resources/AuditLogs/`, `app/Filament/Admin/Pages/LegalDocuments.php`, `resources/views/filament/admin/legal-documents.blade.php`
- Modify: `lang/tr/admin.php`
- Test: `tests/Feature/AdminLogsTest.php`

**Interfaces:**
- Consumes: `WhatsAppConnection::templates` (dizi: şablon adı → durum), `LegalDocuments::keys/title/version/render` (Task 2), `AuditLog`.

- [ ] **Step 1: Testleri yaz** (`AdminLogsTest`)
  - `lists whatsapp connections with template states`: kiracı, numara, durum, son hata, bağlanma/kopma zamanı; detay satırında her şablonun durumu (`APPROVED`/`PENDING`/`REJECTED`). Filtre "Kopan" (mevcut `whatsapp_broken` kuralı: `last_error != 'tenant'`). `access_token` hiçbir yerde görünmez.
  - `lists the audit trail`: eylem, yapan (e-posta), konu türü ve id, zaman, `meta` JSON; filtreler eylem, yapan, tarih aralığı; görüntüleme kayıtları (`impersonation.*`) filtrelenebilir. Düzenleme/silme yok.
  - `previews legal documents`: sayfada her anahtar, sürüm, kapsam ve örnek veriyle (`Örnek İşletme`) üretilmiş metin.
- [ ] **Step 2: Kırmızı gör**
- [ ] **Step 3: Kaynaklar ve sayfa** — Tenants listesindeki WhatsApp sütunu yerinde kalır. Gezinme grubu `admin.nav.system`.
- [ ] **Step 4: Yeşil gör, tüm takım**
- [ ] **Step 5: Commit** — `feat: superadmin WhatsApp bağlantıları, işlem geçmişi, yasal metin önizleme`

### Task 9: Destek talepleri

**Files:**
- Create: `database/migrations/2026_11_29_000004_create_support_tables.php`, `app/Models/SupportTicket.php`, `app/Models/SupportMessage.php`, `app/Filament/Esnaf/Pages/Support.php` + görünüm, `app/Filament/Admin/Resources/SupportTickets/`, `app/Notifications/SupportReplied.php`, `lang/tr/support.php`
- Test: `tests/Feature/SupportTest.php`

**Interfaces:**
- Produces:
  - `support_tickets`: `tenant_id`, `user_id` (açan), `subject` (en fazla 120), `status` (`open` | `answered` | `closed`), zaman damgaları. `support_messages`: `tenant_id`, `support_ticket_id` (bileşik FK), `user_id`, `from_platform` (bool), `body` (text, en fazla 5000). İkisi de RLS'li kiracı tablosu.
  - `SupportTicket::reply(User $by, string $body, bool $fromPlatform): SupportMessage` — durum: platform yanıtı → `answered`, esnaf yanıtı → `open`. Kapalı talebe esnaf yazarsa yeniden `open`.

- [ ] **Step 1: Testleri yaz** (`SupportTest`)
  - `lets a tenant user open a ticket and reply`: esnaf sayfasında talep aç, mesaj yaz; yalnızca kendi kiracısının talepleri listelenir (RLS).
  - `lets the superadmin answer and close`: admin kaynağında tüm kiracıların talepleri; yanıt → `answered`, açan kullanıcıya `SupportReplied` bildirimi (panel zili); "Kapat" → `closed`.
  - `limits ticket creation`: kullanıcı başına saatte 5 yeni talep.
  - `escapes message bodies`: `<script>` gövdesi kaçışlı görünür.
- [ ] **Step 2: Kırmızı gör**
- [ ] **Step 3: Göç ve modeller** — Kiracı tablosu kurallarına göre (`RlsCoverageTest`).
- [ ] **Step 4: Esnaf sayfası ve admin kaynağı** — Esnaf: liste + seçili talebin konuşması + yanıt kutusu (Filament bileşenleri, Tailwind yalnızca `resources/views/filament` altında). Admin: liste (filtre: durum), görüntüleme sayfasında konuşma ve "Yanıtla", "Kapat" eylemleri. Gezinme rozeti: `open` sayısı.
- [ ] **Step 5: Yeşil gör, tüm takım**
- [ ] **Step 6: Commit** — `feat: destek talepleri (esnaf ve superadmin)`

### Task 10: 2FA zorunluluğu ve istek sınırı koruma testi

**Files:**
- Create: `app/Auth/RequireOwnerMfa.php`, `tests/Feature/RateLimitCoverageTest.php`
- Modify: `app/Providers/Filament/EsnafPanelProvider.php`, `app/Filament/Esnaf/Pages/PayoutSettings.php`, `app/Filament/Esnaf/Pages/OwnPaymentSettings.php`, `lang/tr/panel.php`
- Test: `tests/Feature/OwnerMfaTest.php`

**Interfaces:**
- Consumes: `Impersonation::active()` (Task 6).
- Produces: `RequireOwnerMfa extends EnsureMultiFactorAuthenticationIsEnabled` (`handle` geçer: 2FA kuruluysa, görüntülemedeyse ya da `RequireOwnerMfa::needs(User $user): bool` yanlışsa). `needs`: kullanıcı sahibi olduğu bir kiracıda `payout_profiles` ya da `tenant_payment_accounts` kaydına sahip. Esnaf paneli: `->multiFactorAuthentication([...], isRequired: true)` + `->multiFactorAuthenticationRequiredMiddlewareName(RequireOwnerMfa::class)`.

- [ ] **Step 1: Testleri yaz**
  - `OwnerMfaTest`: `requires 2FA for an owner with payout details but not for staff or a new owner` (ödeme bilgili sahip → kurulum sayfasına yönlenir; aynı kiracının personeli ve ödeme bilgisi olmayan yeni sahip → panel 200; 2FA kurulu sahip → 200; görüntüleme sırasında → 200). `asks for 2FA before payout details are entered` (2FA'sız sahip "Ödeme alma" ve "Kendi ödeme hesabın" sayfalarını açınca kurulum sayfasına yönlenir; bu sayfalarda bir not: "Ödeme bilgilerini korumak için önce iki aşamalı doğrulamayı kur."). `still lets the owner finish setup in five minutes` (kayıt → işletme → sihirbaz → Bugün akışı 2FA sorulmadan biter; mevcut `SetupWizardTest` akışını kullan).
  - `RateLimitCoverageTest`: `throttles every write route outside Filament and Livewire` — `Route::getRoutes()` içinde yöntemi `GET`/`HEAD` olmayan, adı `filament.` ya da `livewire.` ile başlamayan her rotanın ara katmanlarında `throttle:` ile başlayan bir öğe var. Bulunamayanlar test mesajında listelenir.
- [ ] **Step 2: Kırmızı gör**
- [ ] **Step 3: Ara katman ve panel ayarı** — Ödeme sayfalarının `mount()` başında: sahip 2FA'sızsa `redirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl())` ve oturuma not (`session()->flash`). Kurulum sayfasındaki not `PanelsRenderHook` ile gösterilir.
- [ ] **Step 4: Eksik sınırlar** — Koruma testinin bulduğu rotalara `throttle` ekle.
- [ ] **Step 5: Yeşil gör, tüm takım**
- [ ] **Step 6: Commit** — `feat: ödeme bilgisi olan sahip için zorunlu 2FA, istek sınırı koruma testi`

### Task 11: Faz kapısı

**Files:**
- Create: `docs/superpowers/kvkk-guvenlik-kontrol-listesi.md`
- Modify: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md` ("Faz 8'den sonraki fazlara devredilenler")

- [ ] **Step 1: Kontrol listesini yaz** — Her satır: madde, spec bölümü, durum (`kodda`, `kullanıcı işi`, `Faz 9`), kanıt (test adı ya da dosya). Kapsar: aydınlatma (platform, müşteri), açık rıza gerekmeyen işlemler ve avukata sorulacak olanlar (danışan notları özel nitelikli veri, dijital içerikte cayma, üyelik yenileme maddesi), çerez, ilgili kişi talepleri, saklama süreleri, roller ve veri işleme sözleşmesi, yurt dışı aktarım (standart sözleşme + 5 iş günü içinde KVKK bildirimi: kullanıcı işi), VERBİS (kullanıcı/avukat), ETBİS (kullanıcı/avukat), şifreli alanlar, 2FA, istek sınırları, işlem geçmişi, gözünden görüntüleme, Google Takvim'de kalan etkinlikler (bilinen sınır).
- [ ] **Step 2: Tarayıcıda dene** — Yerelde: `/yasal/aydinlatma`, `/kadirberber/kvkk`, randevu penceresinde aydınlatma linki, Randevularım'dan veri indirme ve silme talebi, esnaf panelinde talebi onaylama, superadmin'de "Gözünden bak" → şerit → "Çık", destek talebi açma ve yanıtlama, ödeme bilgili sahipte 2FA yönlendirmesi. Bulguları düzelt, ayrı commit.
- [ ] **Step 3: Faz kapısı kontrol listesi** (yol haritası): `php artisan test`, `vendor/bin/pint --test`, tüm kutular `[x]`, `git tag faz-08-tamam`, `PROGRESS.md` (Faz 8 tamamlandı, Faz 9 onay bekliyor), kullanıcıya özet. **DUR**, "devam" bekle.
