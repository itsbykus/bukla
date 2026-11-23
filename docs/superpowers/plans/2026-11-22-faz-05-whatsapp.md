# Faz 5: WhatsApp Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Esnaf kendi WhatsApp numarasını panelden Embedded Signup v4 ile bağlar (WhatsApp Business uygulamasını kullanmaya devam ederek). Müşteriye onay, hatırlatma, erteleme, iptal ve dijital teslim mesajları esnafın numarasından gider. Numarası bağlı olmayan esnafta paketin kuralı uygulanır. Doğrulama kodu platformun numarasından gider. Kopan bağlantı panelde ve superadmin'de görünür.

**Architecture:**
- Uygulama yalnızca `WhatsAppGateway` arayüzünü görür. `CloudApiGateway` sürücüsü Meta Graph API'yi Laravel `Http` istemcisiyle çağırır. `FakeWhatsApp` testlerde ve Meta hesabı olmayan yerel ortamda kullanılır. Bu, Faz 3'teki ödeme sürücüsüyle aynı düzendir ve hatada kapalı kalır: üretimde sahte sürücü reddedilir.
- Her mesaj tek bir yerden geçer: `CustomerMessenger`.
  - Kanalı seçer: esnafın numarası, platformun numarası, e-posta ya da hiçbiri.
  - Platform numarasındaki aylık sınırı sayar.
  - Her gönderimi `customer_messages` tablosuna yazar. Bu satır hem kayıt hem de aynı mesajın iki kez gitmesine karşı kilittir (`dedupe_key`).
  - Kuyrukta çalışır. Faz 4'te öğrenilen kurala göre iş yalnızca id taşır ve `CurrentTenant::run()` içinde yürür.
- Tetikleyiciler:
  - Randevu onayı, erteleme ve iptal mesajları tek bir `AppointmentObserver`'dan çıkar. Böylece panel, randevu penceresi, ödeme dönüşü ve Randevularım ayrı ayrı uğraşmaz.
  - Hatırlatmalar zamanlayıcıdan gider.
  - Dijital teslim mesajı `FulfilPurchase`'tan gider.

**Tech Stack:** Laravel 13, PostgreSQL 17, Filament 5, Livewire 4 + Alpine, Pest 4, Laravel HTTP istemcisi. Esnaf panelinde Meta'nın Facebook JS SDK'sı (`connect.facebook.net`) yalnızca WhatsApp sayfasında yüklenir. Yeni composer paketi yok.

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` (§7 adım 3 ve 6, §9 WhatsApp, §11 paketler, §12 esnaf paneli WhatsApp bölümü)

**Meta kaynakları** (2026-11-23'te belgelerden doğrulandı; belirsiz olanlar "Doğrulanacak" diye işaretli ve Meta test uygulaması gelince Task 8'deki komutla denenir):
- Embedded Signup v4. Coexistence için `extras.featureType = 'whatsapp_business_app_onboarding'` ve `extras.sessionInfoVersion = '3'` kullanılır. Eski `coexistence` değeri artık geçersizdir. v4 önce numarayı sorar, numara WhatsApp Business uygulamasında kullanılıyorsa coexistence akışına kendiliğinden geçer.
- Pencereden gelen `message` olayı (`type: 'WA_EMBEDDED_SIGNUP'`):
  - Normal akışta `event: 'FINISH'` ve `data.{phone_number_id, waba_id}` gelir.
  - Coexistence'ta `event: 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'` ve `data.waba_id` gelir. Doğrulanacak: `phone_number_id` bu olayda da var mı, yoksa `GET /{waba_id}/phone_numbers` ile mi alınır.
- Kod mesajı `authentication` kategorisinde, `otp_type: 'copy_code'` düğmeli bir şablondur. Kod hem gövde parametresinde hem de `button`/`sub_type: 'url'`/`index: '0'` parametresinde gönderilir.
- Webhook imzası `X-Hub-Signature-256: sha256=` + `hash_hmac('sha256', ham gövde, app_secret)`.

## Global Constraints

- Faz 1–4'ün tüm kısıtları geçerli: yalnızca yerel git, kuruş ve UTC, metinler `lang/tr`'de "sen" diliyle, renkler `tokens.css`'ten, kiracı tablolarında `tenant_id` + `Rls::enable` + `BelongsToTenant` + bileşik FK (`RlsCoverageTest`).
- **Kuyruk kuralı (Faz 4):** Kiracı verisi taşıyan işler model değil id saklar ve işini `CurrentTenant::run()` içinde yapar. `SerializesModels` kullanılmaz.
- **Yeni dış bağımlılık yok.** Graph çağrıları `Illuminate\Support\Facades\Http` ile yapılır.
- **Ortam değişkenleri** `.env.example`'a değersiz yazılır, `config/whatsapp.php`'den okunur:
  - `WHATSAPP_DRIVER` (`fake` | `cloud`; varsayılan `fake`, üretimde `fake` reddedilir)
  - `WHATSAPP_GRAPH_VERSION` (varsayılan `v23.0`; Doğrulanacak: güncel sürüm)
  - `WHATSAPP_APP_ID`, `WHATSAPP_APP_SECRET`, `WHATSAPP_CONFIG_ID` (Embedded Signup yapılandırması)
  - `WHATSAPP_WEBHOOK_VERIFY_TOKEN`
  - `WHATSAPP_PLATFORM_WABA_ID`, `WHATSAPP_PLATFORM_PHONE_NUMBER_ID`, `WHATSAPP_PLATFORM_TOKEN` (platform numarası; system user token)
- **Telefon biçimi:** Meta'ya `to` alanı `+` olmadan gönderilir (`ltrim($e164, '+')`). Uygulamanın geri kalanı E.164 kullanmaya devam eder.
- **Kanal kuralı [Karar §9, §16]** (`CustomerMessenger::channelFor`):
  1. Esnafın bağlantısı `connected` ve ilgili şablon `APPROVED` ise → `tenant` (esnafın numarası).
  2. Değilse ve paketinde `PlatformWhatsappFallback` varsa, bu ay platform numarasından giden mesaj sayısı `plans.platform_whatsapp_monthly_limit` altındaysa → `platform`.
  3. Değilse müşterinin e-postası varsa → `email`.
  4. Hiçbiri yoksa → `none` (satır yine yazılır, panelde "gönderilemedi" görünür).
- Ay sınırı kiracının saat diliminde ayın başından sayılır. Sayım, kiracı satırı `lockForUpdate` ile kilitlenerek yapılır; aynı anda gelen iki mesaj sınırı aşamaz.
- **Kod mesajı (OTP) her zaman platform numarasından gider.** Kiracıya ait değildir, `customer_messages`'a yazılmaz ve aylık sınıra sayılmaz.
- **Şablonlar** (`config/whatsapp.php`, `templates` anahtarı). Gövde metni `lang/{locale}/whatsapp.php`'deki aynı anahtardan gelir. E-posta yedeği de aynı metni kullanır. Değişkenler sırayla `{{1}}`, `{{2}}`… biçimindedir.

  | Anahtar | Şablon adı | Kategori | Parametreler (sırayla) | Nerede oluşturulur |
  |---|---|---|---|---|
  | `confirmation` | `bukla_randevu_onay` | UTILITY | ad, işletme, hizmet, tarih-saat, Randevularım linki | esnaf + platform |
  | `reminder` | `bukla_randevu_hatirlatma` | UTILITY | ad, işletme, hizmet, tarih-saat, Randevularım linki | esnaf + platform |
  | `rescheduled` | `bukla_randevu_erteleme` | UTILITY | ad, işletme, hizmet, yeni tarih-saat, Randevularım linki | esnaf + platform |
  | `cancelled` | `bukla_randevu_iptal` | UTILITY | ad, işletme, hizmet, tarih-saat | esnaf + platform |
  | `digital` | `bukla_dosya_teslim` | UTILITY | ad, işletme, ürün, indirme linki | esnaf + platform |
  | `otp` | `bukla_dogrulama_kodu` | AUTHENTICATION | kod (copy_code düğmesi) | yalnızca platform |

  Linkler gövde parametresi olarak gider (Doğrulanacak: Meta'nın gövdede URL kabul ettiği ve şablon onayına engel olmadığı).
- **Kopan bağlantı sayılan hata kodları** (`WhatsAppError::disconnects()`): `190` (token geçersiz), `200`, `10` (izin yok), `131031` (hesap kilitli), `133010` (numara kayıtlı değil). Doğrulanacak. Bu kodlardan biri gelince bağlantı `disconnected` olur ve mesaj aynı gönderimde kurala göre bir sonraki kanaldan denenir.
- Kiracı ayarı `reminder_hours`: JSON dizi, varsayılan `[24, 2]`. Her eleman 1–168 arasıdır, en çok 2 eleman olabilir. Boş dizi hatırlatma yok demektir.
- Bu fazda **olmayanlar:**
  - Paket bakiyesi mesajı ve esnafın elle gönderdiği ödeme linki (§9 listesinde var, yol haritasında yok; Faz 6).
  - Yapay zekâ ile WhatsApp randevusu (Faz 10).
  - Coexistence'ta eski sohbet ve kişi eşitlemesi (gerekmiyor).
  - Gelen mesajlara cevap ve sohbet ekranı.
  - EN şablonları (EN dili Faz 10). Yapı yine dil bazlı kurulur.

## Review Focus

1. **Aynı hatırlatmanın iki kez gitmesi:** Zamanlayıcı üst üste çalışır ya da iki işçi aynı işi alır. Müşteriye tek mesaj gitmeli. Ertelenen randevunun hatırlatması ise yeni saat için yeniden gitmeli. Test Task 5'te: `sends each reminder once, and again after a reschedule`.
2. **Platform sınırında yarış:** Sınırın bir altındayken iki mesaj aynı anda gelir. En çok biri platformdan gitmeli, diğeri e-postaya düşmeli. Test Task 4'te: `never goes over the monthly platform limit`.
3. **Sahte Embedded Signup verisi:** Tarayıcı başka bir işletmenin `waba_id` ya da `phone_number_id` değerini gönderir. Bağlantı kurulmamalı. Test Task 3'te: `refuses ids that the exchanged token does not own`.
4. **Sahte ya da başka kiracıya ait webhook:** İmzası yanlış istek 401 almalı. A kiracısının WABA'sına ait bir olay B kiracısını etkilememeli. Test Task 6'da: `rejects a bad signature`, `changes only the tenant that owns the WABA`.
5. **İptal edilmiş ya da geçmiş randevuya mesaj:** İptal edilen randevunun hatırlatması gitmemeli. Ödeme süresi dolduğu için düşen rezerv (`hold_expired`) için "iptal edildi" mesajı gitmemeli. Testler Task 5'te: `skips reminders for cancelled appointments`, `stays silent when a payment hold just expires`.

---

## Dosya yapısı

```
app/
  WhatsApp/
    WhatsAppGateway.php          # interface
    WhatsAppError.php            # exception: code, disconnects()
    FakeWhatsApp.php
    CloudApiGateway.php
    WebhookSignature.php
    ConnectWhatsApp.php          # Embedded Signup sonrası: token, sahiplik, abone, kayıt
    SyncTemplates.php            # şablonları bir WABA'da oluşturur
    HandleWebhook.php
  Messaging/
    MessageKind.php              # enum
    CustomerMessenger.php        # kanal kuralı + gönderim + kayıt
    SendCustomerMessage.php      # job (id'lerle)
    SendDueReminders.php
    AppointmentObserver.php
    CustomerMessageMail.php      # e-posta yedeği
  Customers/Otp/WhatsAppOtpSender.php
  Models/{WhatsAppConnection,CustomerMessage}.php
  Filament/Esnaf/Pages/WhatsAppSettings.php (+ görünüm)
  Http/Controllers/WhatsAppWebhookController.php
  Console/Commands/WhatsAppPlatformTemplates.php
config/whatsapp.php
lang/tr/whatsapp.php
```

---

### Task 1: WhatsApp veri modeli, arayüz ve sahte sürücü

**Files:**
- Create: migration `2026_11_25_000001_create_whatsapp_tables.php`, `app/Models/{WhatsAppConnection,CustomerMessage}.php` (+ factory'ler), `app/WhatsApp/{WhatsAppGateway,WhatsAppError,FakeWhatsApp}.php`, `app/Messaging/MessageKind.php`, `config/whatsapp.php`, `lang/tr/whatsapp.php`
- Modify: `app/Providers/AppServiceProvider.php`, `app/Models/Tenant.php`, `.env.example`, `phpunit.xml` (`WHATSAPP_DRIVER=fake`)
- Test: `tests/Feature/WhatsAppSchemaTest.php`

**Interfaces:**
- Produces:
  - `whatsapp_connections` tablosu (kiracı başına bir satır, `unique(tenant_id)`):
    - Meta kimlikleri: `waba_id` (unique), `phone_number_id`, `display_phone`
    - `access_token` (encrypted cast), `coexistence` (bool)
    - Durum: `status` (`connected|disconnected`), `last_error` (null), `connected_at`, `disconnected_at`
    - `templates` (json, `{"bukla_randevu_onay": "APPROVED", …}`)
  - `customer_messages` tablosu:
    - İlişkiler: `customer_id`, `appointment_id` (null), `order_id` (null); hepsi bileşik FK
    - Mesaj: `kind`, `channel` (`tenant|platform|email|none`), `status` (`queued|sent|delivered|read|failed`), `provider_message_id` (null, index), `error` (null), `sent_at`
    - `dedupe_key` (null) ve `unique(tenant_id, dedupe_key)`
    - `index(tenant_id, channel, created_at)` (aylık sayım için)
  - `tenants.reminder_hours` (json, varsayılan `[24,2]`)
  - `MessageKind` enum: `confirmation|reminder|rescheduled|cancelled|digital`. `template(): string` metodu şablon adını `config('whatsapp.templates')`'ten verir.
  - `WhatsAppGateway`:
    ```php
    interface WhatsAppGateway {
        /** @param list<string> $bodyParams  @return string provider message id */
        public function sendTemplate(string $phoneNumberId, string $token, string $to, string $template, string $locale, array $bodyParams, ?string $otpButtonParam = null): string;
        public function exchangeCode(string $code): string;                       // business token
        /** @return list<array{id: string, display_phone_number: string}> */
        public function phoneNumbers(string $wabaId, string $token): array;
        public function subscribeApp(string $wabaId, string $token): void;
        public function registerPhone(string $phoneNumberId, string $token, string $pin): void;
        /** @return string status from Meta, e.g. PENDING | APPROVED | REJECTED */
        public function createTemplate(string $wabaId, string $token, string $name, string $category, string $locale, string $body, int $paramCount): string;
    }
    ```
  - `WhatsAppError extends RuntimeException`: `public int $metaCode`, `disconnects(): bool` (Global Constraints'teki kodlar)
  - `FakeWhatsApp`:
    - Çağrıları `public array $calls` içinde tutar.
    - `failNext(string $method, int $code)` bir sonraki çağrıda hata attırır.
    - `owns(string $wabaId, array $phones)` hangi WABA'ya hangi numaraların ait olduğunu ayarlar.
    - `sendTemplate` `wamid.fake-{n}` döner.
  - `Tenant::whatsapp(): HasOne` ilişkisi ve `Tenant::whatsappReady(string $template): bool`: bağlantı `connected` ve `templates[$template] === 'APPROVED'` ise `true`.
  - `lang/tr/whatsapp.php`:
    - `templates.{kind}`: gövde metinleri (Global Constraints tablosundaki sırayla `:1`… yerine `{{1}}`… kullanılır; e-posta için `CustomerMessenger` değiştirir)
    - `subjects.{kind}`: e-posta konuları
    - Panel metinleri

- [x] **Step 1: Write the failing tests** (`tests/Feature/WhatsAppSchemaTest.php`)
  - `it('keeps one connection per tenant and encrypts the token')`
  - `it('refuses the same dedupe key twice in a tenant')`: `UniqueConstraintViolationException`
  - `it('binds the fake gateway by default and refuses it in production')`
  - `it('knows when a template is ready to use')`: `whatsappReady` bağlantı yokken, `disconnected` iken ve şablon `PENDING` iken `false`, hepsi tamamken `true`
  - `it('has a body for every template kind in Turkish')`: `MessageKind::cases()` için `lang('whatsapp.templates.{kind}')` var ve `{{n}}` sayısı config'deki parametre sayısına eşit
  - `RlsCoverageTest` yeşil kalır.
- [x] **Step 2:** Run: `php artisan test tests/Feature/WhatsAppSchemaTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: WhatsApp veri modeli, sağlayıcıdan bağımsız arayüz ve sahte sürücü"`

---

### Task 2: Meta Cloud API sürücüsü ve webhook imzası

**Files:**
- Create: `app/WhatsApp/{CloudApiGateway,WebhookSignature}.php`
- Test: `tests/Feature/CloudApiGatewayTest.php`

**Interfaces:**
- Consumes: Task 1'deki arayüz ve `WhatsAppError`
- Produces:
  - `CloudApiGateway::fromConfig(): self`. Taban adres `https://graph.facebook.com/{graph_version}`.
  - `WebhookSignature::valid(string $rawBody, ?string $header, string $appSecret): bool`. `hash_equals` ile karşılaştırır, başlık yoksa `false` döner.

  | Metot | İstek |
  |---|---|
  | `sendTemplate` | `POST /{phoneNumberId}/messages`, Bearer token, `{messaging_product:'whatsapp', to, type:'template', template:{name, language:{code: locale}, components:[{type:'body', parameters:[{type:'text', text}…]}] }}`. `otpButtonParam` verilmişse `{type:'button', sub_type:'url', index:'0', parameters:[{type:'text', text: code}]}` eklenir. Yanıt `messages[0].id`. |
  | `exchangeCode` | `GET /oauth/access_token?client_id&client_secret&code` → `access_token` |
  | `phoneNumbers` | `GET /{wabaId}/phone_numbers?fields=id,display_phone_number` → `data` |
  | `subscribeApp` | `POST /{wabaId}/subscribed_apps` |
  | `registerPhone` | `POST /{phoneNumberId}/register` `{messaging_product:'whatsapp', pin}` |
  | `createTemplate` | `POST /{wabaId}/message_templates` `{name, language, category, components:[{type:'BODY', text, example:{body_text:[[…örnek değerler…]]}}]}`. AUTHENTICATION için `components:[{type:'BODY', add_security_recommendation:true}, {type:'BUTTONS', buttons:[{type:'OTP', otp_type:'COPY_CODE'}]}]`. Yanıt `status`. |

  - Hata yanıtı `{error:{code, message}}` → `WhatsAppError(message, metaCode: code)`. HTTP 5xx ve bağlantı hatası `metaCode: 0` olur ve bağlantıyı koparmaz.

- [x] **Step 1: Write the failing tests** (`Http::fake`)
  - `it('sends a template with body parameters to a number without the plus')`
  - `it('adds the copy code button for an authentication template')`
  - `it('exchanges the signup code for a token')`
  - `it('lists, subscribes and registers with the documented paths')`
  - `it('creates a utility template with example values and an authentication template with an OTP button')`
  - `it('turns a Meta error into WhatsAppError and knows which codes disconnect')`: `190` → `disconnects()` `true`, `131026` (alıcı WhatsApp kullanmıyor) → `false`
  - `it('checks the webhook signature over the raw body')`: testte `hash_hmac` ile hesaplanan imza kabul, bir karakteri değişmiş imza ve eksik başlık red
- [x] **Step 2:** Run: `php artisan test tests/Feature/CloudApiGatewayTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: Meta Cloud API sürücüsü ve webhook imza doğrulaması"`

---

### Task 3: Esnaf paneli WhatsApp sayfası ve Embedded Signup

**Files:**
- Create: `app/WhatsApp/{ConnectWhatsApp,SyncTemplates}.php`, `app/WhatsApp/SyncTemplatesJob.php`, `app/Filament/Esnaf/Pages/WhatsAppSettings.php`, `resources/views/filament/esnaf/pages/whatsapp-settings.blade.php`
- Modify: `app/Providers/Filament/EsnafPanelProvider.php`, `lang/tr/whatsapp.php`
- Test: `tests/Feature/WhatsAppConnectTest.php`

**Interfaces:**
- Consumes: `WhatsAppGateway` (Task 1–2)
- Produces:
  - `ConnectWhatsApp::handle(Tenant $t, string $code, string $wabaId, ?string $phoneNumberId, bool $coexistence): WhatsAppConnection`
    1. `wabaId` ve `phoneNumberId` yalnızca rakamdan oluşmalı, değilse `InvalidArgumentException`.
    2. `exchangeCode($code)` ile token alınır.
    3. `phoneNumbers($wabaId, $token)` listesi alınır. `phoneNumberId` verilmişse listede olmalı, verilmemişse (coexistence) listedeki tek numara kullanılır. Liste boşsa ya da numara listede yoksa `WhatsAppError(metaCode: 0)` atılır ve hiçbir şey yazılmaz. Bu, başka bir işletmenin id'leriyle bağlanmayı engeller.
    4. `subscribeApp($wabaId, $token)` çağrılır.
    5. Coexistence değilse `registerPhone` rastgele 6 haneli bir PIN ile çağrılır.
    6. Bağlantı satırı oluşturulur ya da güncellenir: `status=connected`, `templates={}`, `connected_at=now`.
    7. `SyncTemplatesJob` (yalnızca kiracı id'si taşır) kuyruğa alınır.
  - `SyncTemplates::forTenant(Tenant $t): void`: kiracının dilinde `confirmation|reminder|rescheduled|cancelled|digital` şablonlarını `createTemplate` ile oluşturur ve dönen durumları `templates` alanına yazar. "Zaten var" hatası (Doğrulanacak: kod) durumu değiştirmez.
  - `SyncTemplates::forPlatform(): void`: aynı şablonlar ve `otp`, platform WABA'sında oluşturulur (Task 7'deki komut çağırır).
  - Sayfa: **WhatsApp** (`/panel/{tenant}/whatsapp`, yalnızca owner).
    - Durum kartı: "Bağlı: +90 532 … · Şablonlar: 5/5 onaylı" ya da "Bağlı değil" ya da "Bağlantı koptu: {sebep}".
    - Bağlı değilken paket kuralı yazar:
      - Başlangıç'ta: "Bildirimler müşteriye e-postayla gider."
      - Standart ve Pro'da: "Bildirimler Bukla'nın numarasından gider (bu ay {n}/{limit})."
    - "WhatsApp'ı bağla" düğmesi Facebook JS SDK'yı yükler ve `FB.login(cb, {config_id, response_type:'code', override_default_response_type:true, extras:{setup:{}, featureType:'whatsapp_business_app_onboarding', sessionInfoVersion:'3'}})` çağırır. `message` olayından gelen `waba_id` ve `phone_number_id`, kod geldiğinde Livewire `complete(code, wabaId, phoneNumberId, coexistence)` eylemine gönderilir. Olayın `origin` değeri `https://www.facebook.com` ya da `https://web.facebook.com` olmalıdır.
    - "Bağlantıyı kaldır" düğmesi bağlantıyı `disconnected` yapar ve token'ı siler (`access_token=null`).
    - Hatırlatma saatleri alanı: iki sayı kutusu (`reminder_hours`), "0 ya da boş = yok".
    - Şablon önizlemesi: `lang('whatsapp.templates.*')` metinleri örnek değerlerle gösterilir.
  - `WHATSAPP_DRIVER=fake` iken düğme SDK yerine "Deneme bağlantısı kur" der ve sahte değerlerle `complete` çağırır (yerel deneme için).

- [x] **Step 1: Write the failing tests** (`FakeWhatsApp`, `Queue::fake`)
  - `it('connects a number and queues the templates')`: `complete('code', '111', '222', false)` → bağlantı `connected`, `phone_number_id=222`, `registerPhone` çağrıldı, `SyncTemplatesJob` kuyrukta
  - `it('connects a coexistence number without registering it')`: `phoneNumberId` boş, liste tek numara → o numara kullanılır, `registerPhone` çağrılmaz
  - `it('refuses ids that the exchanged token does not own')`: `owns('111', ['333'])` iken `complete(…,'111','222')` → bağlantı yok, sayfada hata
  - `it('creates the five templates in the tenant language and stores their status')`
  - `it('saves reminder hours and rejects more than two or out of range')`
  - `it('shows the plan rule and this month\'s count when not connected')`
  - `it('disconnects and forgets the token')`
  - `it('hides the page from staff')`: 403
- [x] **Step 2:** Run: `php artisan test tests/Feature/WhatsAppConnectTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: esnaf WhatsApp bağlantısı (Embedded Signup v4, coexistence) ve şablonlar"`

---

### Task 4: Kanal kuralı ve gönderim

**Files:**
- Create: `app/Messaging/{CustomerMessenger,SendCustomerMessage,CustomerMessageMail}.php`, `resources/views/mail/customer-message.blade.php`
- Modify: `app/Models/CustomerMessage.php`
- Test: `tests/Feature/CustomerMessengerTest.php`

**Interfaces:**
- Consumes: Task 1 (modeller, `whatsappReady`, `MessageKind`), `Entitlements::can(PlatformWhatsappFallback)`, `Entitlements::limit(Limit::PlatformWhatsappMessages)`
- Produces:
  - `CustomerMessenger::send(MessageKind $kind, Customer $c, array $params, ?Appointment $a = null, ?Order $o = null, ?string $dedupeKey = null): ?CustomerMessage`
    - Geçerli kiracıda çalışır. `dedupe_key` doluysa ve aynı anahtar varsa hiçbir şey yapmadan `null` döner. Aynı anahtar aynı anda gelirse unique kısıtı ikinciyi durdurur, o da `null` döner.
    - Kanal Global Constraints'teki kurala göre seçilir. Platform sayımı kiracı satırı kilitlenerek yapılır.
    - `tenant` ya da `platform` kanalında `sendTemplate` çağrılır.
      - `WhatsAppError` gelir ve `disconnects()` doğruysa: `tenant` kanalında bağlantı `disconnected` olur, `last_error` yazılır ve kural bir sonraki kanalla yeniden uygulanır.
      - Diğer hatalarda satır `failed` olur ve `error` yazılır.
    - `email` kanalında `CustomerMessageMail` hemen gönderilir (zaten kuyruktayız). Konu `whatsapp.subjects.{kind}`, gövde şablon metninin parametreler yerleştirilmiş hâlidir.
    - Her durumda bir `customer_messages` satırı yazılır.
  - `SendCustomerMessage` işi:
    - `__construct(string $tenantId, string $kind, int $customerId, array $params, ?int $appointmentId, ?string $orderId, ?string $dedupeKey)`
    - `handle()` kiracıyı bulur ve `CurrentTenant::run` içinde `CustomerMessenger::send` çağırır.
    - `$tries = 3`, `$backoff = 60`.
  - `CustomerMessenger::dispatch(...)`: aynı imzalı yardımcıdır, işi `afterCommit` ile kuyruğa alır. Tetikleyiciler bunu kullanır.
  - `CustomerMessenger::platformCountThisMonth(Tenant $t): int`: panel sayfası da bunu kullanır.

- [x] **Step 1: Write the failing tests** (`FakeWhatsApp`, `Mail::fake`)
  - `it('sends from the tenant number when connected and the template is approved')`: `to` alanı `905321234567`
  - `it('falls back to the platform number on Standart and counts it')`
  - `it('emails on Başlangıç and records email')`
  - `it('records none when there is no channel')`
  - `it('switches to email after the monthly platform limit')`: limit 2 → üçüncüsü `email`
  - `it('never goes over the monthly platform limit')`: limit 1, iki gönderim ayrı işlemlerde sırayla, kilit sorgusu (`DB::listen` ile `for update` görülür) → biri `platform`, biri `email`
  - `it('marks the connection broken and retries on the next channel')`: `failNext('sendTemplate', 190)` → bağlantı `disconnected`, mesaj `platform` ya da `email` kanalından gider
  - `it('keeps the connection on an ordinary failure')`: `131026` → satır `failed`, bağlantı `connected`
  - `it('sends a dedupe key only once')`
  - `it('runs the queued job inside the tenant')`: iş `serialize`/`unserialize` edilip kiracı bağlamı olmadan çalıştırılır ve mesaj gider (Faz 4 dersi)
- [x] **Step 2:** Run: `php artisan test tests/Feature/CustomerMessengerTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS
- [x] **Step 5: Commit** — `git commit -m "feat: müşteri mesajı kanal kuralı (esnaf numarası, platform numarası + aylık sınır, e-posta)"`

---

### Task 5: Tetikleyiciler: onay, erteleme, iptal, hatırlatma, dijital teslim

**Files:**
- Create: `app/Messaging/{AppointmentObserver,SendDueReminders}.php`
- Modify: `app/Models/Appointment.php` (`#[ObservedBy]`), `app/Payments/Checkout/FulfilPurchase.php`, `routes/console.php`
- Test: `tests/Feature/MessageTriggersTest.php`

**Interfaces:**
- Consumes: `CustomerMessenger::dispatch` (Task 4), `Customer::myBookingsUrl`, `Order::downloadUrl`
- Produces:
  - `AppointmentObserver`:
    - `created` ve durum `confirmed` → `confirmation`, `dedupe_key = "confirmation:{id}"`.
    - `updated`, durum `confirmed` oldu (önceki `pending_payment` ya da `cancelled`) → `confirmation` (aynı anahtar; bir kez).
    - `updated`, durum `confirmed` ve `starts_at` değişti → `rescheduled`, anahtar `"rescheduled:{id}:{starts_at unix}"`.
    - `updated`, durum `cancelled` oldu ve `cancellation_reason` `tenant` ya da `customer` → `cancelled`, anahtar `"cancelled:{id}"`. `hold_expired`, `slot_lost` ve `mismatch` için mesaj gitmez.
    - Parametreler: müşterinin adı (`booked_name`), işletme adı, hizmet adı, kiracı saat diliminde "25 Kasım Çarşamba 14.00", `myBookingsUrl`.
  - `SendDueReminders::handle(?CarbonImmutable $now = null): int`
    - Zamanlayıcıda 10 dakikada bir, `withoutOverlapping`, kiracı kiracı çalışır.
    - Her kiracıda her `h ∈ reminder_hours` için `confirmed` randevuları seçer: `starts_at` değeri `now + h saat − 10 dk` ile `now + h saat` arasında.
    - Her biri için `reminder` gönderilir, anahtar `"reminder:{id}:{h}:{starts_at unix}"`. Ertelenen randevu yeni saati için yeniden hatırlatılır.
    - Kiracılardan biri hata verirse diğerleri devam eder (`report`).
    - Gönderilen sayıyı döner.
  - `FulfilPurchase`: dijital siparişte `digital` mesajı gönderilir, anahtar `"digital:{order_id}"`, parametre `downloadUrl()`. E-posta varsa var olan `DigitalDelivery` e-postası ayrıca gider (spec §7: WhatsApp ve e-posta). Kanal kuralı e-postaya düşerse ikinci bir e-posta gitmez: `CustomerMessenger` `digital` türünde `email` kanalını `none` sayar.

- [x] **Step 1: Write the failing tests** (`FakeWhatsApp` bağlı ve onaylı esnafla, `Queue` sync)
  - `it('confirms a booking from the sheet, a paid return and the panel once each')`
  - `it('tells the customer about a reschedule and a cancellation')`
  - `it('stays silent when a payment hold just expires')`
  - `it('sends each reminder once, and again after a reschedule')`: 24 saat kala `handle()` iki kez çağrılır → bir mesaj. Randevu ertelenir, yeni saate 24 saat kala → bir mesaj daha.
  - `it('skips reminders for cancelled appointments and tenants without reminders')`
  - `it('sends the file link on WhatsApp and the e-mail once')`
  - `it('keeps going when one tenant fails')`
- [x] **Step 2:** Run: `php artisan test tests/Feature/MessageTriggersTest.php` → Expected: FAIL
- [x] **Step 3: Implement**
- [x] **Step 4:** Run: `php artisan test` → Expected: PASS (mevcut testlerde `WHATSAPP_DRIVER=fake` ve bağlantısız esnaf için mesajlar `email`/`none` kaydı üretir; testler etkilenmez)
- [x] **Step 5: Commit** — `git commit -m "feat: randevu onay/erteleme/iptal, hatırlatma ve dijital teslim mesajları"`

---

### Task 6: Webhook, kopan bağlantı uyarısı ve superadmin görünümü

**Files:**
- Create: `app/WhatsApp/HandleWebhook.php`, `app/Http/Controllers/WhatsAppWebhookController.php`, `resources/views/filament/esnaf/whatsapp-banner.blade.php`
- Modify: `routes/web.php`, `bootstrap/app.php` (CSRF muafiyeti `webhooks/whatsapp`), `app/Providers/Filament/EsnafPanelProvider.php` (render hook), `app/Filament/Admin/Resources/Tenants/Tables/TenantsTable.php`
- Test: `tests/Feature/WhatsAppWebhookTest.php`

**Interfaces:**
- Consumes: `WebhookSignature` (Task 2), modeller (Task 1)
- Produces:
  - `GET /webhooks/whatsapp`: `hub.mode=subscribe` ve `hub.verify_token` doğruysa `hub.challenge` düz metin döner, değilse 403.
  - `POST /webhooks/whatsapp` (`throttle:120,1`):
    - İmza yanlışsa 401 döner.
    - Doğruysa `HandleWebhook::handle(array $payload)` çalışır ve 200 döner. Bilinmeyen olaylar yok sayılır.
  - `HandleWebhook`. Her `entry` için `entry.id` WABA id'sidir ve kiracı dar bir RLS bypass ile `whatsapp_connections.waba_id` üzerinden bulunur (OrderLocator düzeni). Platform WABA'sı ya da bilinmeyen WABA ise yalnızca mesaj durumları işlenir. Değişiklik türlerine göre:
    - `field=messages`, `value.statuses[]`: `customer_messages.provider_message_id` ile satır bulunur ve `status` güncellenir (`sent→delivered→read`, `failed` + `errors[0].code`). Sıra geri gitmez: `read` olan satır `delivered` olmaz.
    - `field=account_update`, `value.event ∈ {PARTNER_REMOVED, ACCOUNT_DELETED, DISABLED_UPDATE}` (Doğrulanacak: olay adları) → bağlantı `disconnected`, `last_error = event`.
    - `field=message_template_status_update` → `templates[value.message_template_name] = value.event` (`APPROVED|REJECTED|…`).
  - Esnaf paneli: bağlantı `disconnected` iken her sayfanın üstünde bir şerit görünür: "WhatsApp bağlantın koptu. Bildirimler şu an {kurala göre kanal} gidiyor. Yeniden bağla →".
  - Superadmin Esnaflar tablosu: "WhatsApp" sütunu (Bağlı / Koptu / Yok) ve "Bağlantısı kopanlar" filtresi.

- [ ] **Step 1: Write the failing tests**
  - `it('answers the verification challenge only with the right token')`
  - `it('rejects a bad signature')`
  - `it('updates message status and never goes backwards')`
  - `it('marks the connection broken on partner removal')`
  - `it('changes only the tenant that owns the WABA')`: iki bağlı kiracı, A'nın WABA'sı için `account_update` → yalnızca A `disconnected`
  - `it('stores template approvals')`
  - `it('shows the broken connection banner in the esnaf panel')`
  - `it('lists broken connections for the superadmin')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/WhatsAppWebhookTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: WhatsApp webhook (durum, kopan bağlantı, şablon onayı), panel uyarısı ve superadmin görünümü"`

---

### Task 7: WhatsApp ile doğrulama kodu ve platform şablonları

**Files:**
- Create: `app/Customers/Otp/WhatsAppOtpSender.php`, `app/Console/Commands/WhatsAppPlatformTemplates.php`
- Modify: `app/Providers/AppServiceProvider.php` (`otp.driver` için `whatsapp`), `config/bukla.php` (yorum), `.env.example`
- Test: `tests/Feature/WhatsAppOtpTest.php`

**Interfaces:**
- Consumes: `WhatsAppGateway::sendTemplate` (otp düğmeli), `SyncTemplates::forPlatform`
- Produces:
  - `WhatsAppOtpSender implements OtpSender`: platform numarasından `bukla_dogrulama_kodu` şablonunu `config('app.locale')` dilinde gönderir. Gövde parametresi koddur, `otpButtonParam` da koddur.
  - `OTP_DRIVER=whatsapp` üretimde izinlidir; `log` ve `array` yine reddedilir.
  - `WhatsAppError` gelirse `PhoneVerification::send` bunu müşteriye "Kod şu an gönderilemedi, biraz sonra tekrar dene." olarak gösterir. Gönderim sayılmaz: sınır sayacı gönderimden sonra artar.
  - `php artisan bukla:whatsapp-platform-templates`: `SyncTemplates::forPlatform()` çalışır ve şablon başına durumu yazar.

- [ ] **Step 1: Write the failing tests**
  - `it('sends the code with the copy code button from the platform number')`
  - `it('allows the whatsapp driver in production')`
  - `it('tells the customer when the code could not be sent and does not count it')`
  - `it('creates the platform templates including the authentication one')`
- [ ] **Step 2:** Run: `php artisan test tests/Feature/WhatsAppOtpTest.php` → Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4:** Run: `php artisan test` → Expected: PASS
- [ ] **Step 5: Commit** — `git commit -m "feat: WhatsApp ile doğrulama kodu ve platform şablonları komutu"`

---

### Task 8: Faz kapısı

**Files:**
- Create: `app/Console/Commands/WhatsAppSmoke.php` (`bukla:whatsapp-smoke {to}`; Meta test uygulaması gelince gerçek gönderimi dener, "Doğrulanacak" maddelerini tek tek yazdırır)
- Modify: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`

- [ ] **Step 1: Tarayıcı denemesi** (`WHATSAPP_DRIVER=fake`, `OTP_DRIVER=log`, kuyruk işçisi açık, 390 px). Denenecek akışlar:
  1. Paneldeki "Deneme bağlantısı kur" → durum "Bağlı", şablonlar listesi görünür.
  2. Müşteri randevu alır → `customer_messages`'ta `tenant` kanalıyla `confirmation` satırı oluşur.
  3. Randevularım'dan erteleme ve iptal → `rescheduled` ve `cancelled` satırları.
  4. Webhook'a imzalı `account_update` gönderilir (komut satırından) → panelde şerit görünür, sonraki mesaj kurala göre `platform` ya da `email` kanalından gider.
- [ ] **Step 2:** Run: `php artisan test` → Expected: tüm testler PASS. Run: `vendor/bin/pint --test` → Expected: temiz.
- [ ] **Step 3:** Dalın tamamı incelenir (kullanıcı istemedikçe ajan açılmadan kendi incelemesi). Bulgular düzeltilir, ertelenen küçükler ledger'a yazılır.
- [ ] **Step 4:** Kutular `[x]` yapılır. `git tag faz-05-tamam`, `PROGRESS.md` güncellenir (Faz 5 tamamlandı, Faz 6 onay bekliyor; Meta doğrulama listesi "Kullanıcının işleri"ne eklenir).
- [ ] **Step 5: Commit** — `git commit -m "docs: faz 5 tamamlandı"`. Ardından **DUR**: kullanıcıya özet verilir ve "devam" beklenir.
