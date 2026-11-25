# Faz 10 / Yapay zekâ ile WhatsApp randevusu: Uygulama Planı

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Profesyonel esnafın kendi WhatsApp numarasına müşteri "yarın 3'te boş musunuz?" yazar. Yapay zekâ boş saatleri söyler, müşteri onaylayınca randevuyu oluşturur. Ödeme gerektiren hizmette randevu sayfasının linkini verir, yapamadığı işi esnafa bırakır.

**Architecture:**
- Tasarım §7: "WhatsApp'tan sohbetle, yapay zekâ ile randevu alma. Müşteri 'yarın 3'te boş musunuz?' yazar, randevu oluşur." Yalnızca Profesyonel (`Feature::AiWhatsappBooking`, tablo §11). Yalnızca **esnafın kendi bağlı numarasında**: platform numarası bütün işletmelerin ortak numarasıdır, gelen mesajın hangi işletmeye yazıldığı bilinemez.
- Meta webhook'unun `messages` alanındaki gelen metin mesajları (`value.messages[]`, `type = text`) konuşmaya yazılır ve kuyrukta `AnswerCustomerJob` çalışır. Yanıt, müşterinin yazmasıyla açılan 24 saatlik pencere içinde serbest metin olarak gider (şablon gerekmez, ücretsiz).
- Model: Claude, **Messages API + kendi araç döngümüz** (Claude kararı 2026-11-26): araçlar (boş saat, randevu, randevularım) kiracı bağlamında ve RLS altında bizim kuyruk işçimizde çalışmalı; konuşma geçmişi KVKK gereği yalnızca bizim veritabanımızda, bizim saklama süremizle tutulmalı. Managed Agents bu yüzden kullanılmaz. Model `claude-opus-5-5`, `outputConfig.effort = low` (sohbet işi), `maxTokens` 4096, araçlar `strict: true`, `tool_choice` `auto`.
- Sağlayıcıdan bağımsız arayüz `App\Assistant\AssistantModel` (`turn(string $system, array $tools, array $transcript): AssistantTurn`) + `FakeAssistantModel` (testler, yerel) + `ClaudeAssistantModel` (resmî `anthropic-ai/sdk`). Döngü ve araçlar modelden bağımsızdır.
- Her müşteri mesajı tek bir "tur": geçmiş (son 24 saatin en fazla 20 mesajı, yalnızca metin) + yeni mesaj → en fazla 6 araç turu → yanıt metni. Önceki turların düşünme blokları saklanmaz ve geri gönderilmez; tur içindeki araç döngüsünde model yanıtı (`raw`) olduğu gibi geri verilir.

**Tech Stack:** Laravel 13 kuyruk, Filament 5, Pest, `anthropic-ai/sdk` (PHP, resmî; Task 3'te kurulur).

**Spec:** `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md` §7 (WhatsApp, sonraki aşama), §11 (paket tablosu: yalnızca Profesyonel), §14 (KVKK), §15/9.

## Global Constraints

- Faz 1–10 kısıtları; metinler TR+EN (parite testi); kiracı tablosu kuralları (`Rls::enable`, `BelongsToTenant`, bileşik FK, `RlsCoverageTest`).
- Mesaj gövdeleri şifreli saklanır (`encrypted` cast): danışan mesajları sağlık verisi içerebilir (Faz 8 notlarıyla aynı kural). `bukla:prune` konuşma mesajlarını `legal.retention.messages_months` sonra siler.
- Model hiçbir zaman müşteri notlarını, başka müşterilerin bilgisini ya da ödeme verisini görmez. Araçların gördüğü tek kişi, mesajı yazan telefon numarasıdır (WhatsApp numarası Meta'ca doğrulanmış sayılır: `CustomerData(verified: true)`).
- Randevu yalnızca **ödemesiz** hizmette ve müşteri saat/hizmet/kişiyi açıkça onayladıktan sonra oluşturulur. Ödemeli hizmette araç `payment_required` döner, yanıt işletme sayfasının linkini verir. Numara başına bekleyen randevu sınırı (`tenants.booking_max_open_per_phone`) burada da uygulanır.
- Sınırlar: tur başına en fazla 6 araç çağrısı turu; telefon başına günde en fazla 40 yapay zekâ yanıtı (aşılınca yanıt vermez, konuşma esnafa bırakılır).
- Esnafa bırakma: `hand_off` aracı ya da sınırlar → konuşma 24 saat yapay zekâya kapanır (`paused_until`), sahibe panel bildirimi ("Müşteri WhatsApp'tan yazdı"), müşteriye kısa bilgi.
- Yanıt dili: müşterinin yazdığı dil; belirsizse işletmenin dili.
- Üretimde `bukla:preflight`: `assistant.driver` `claude` ve `ANTHROPIC_API_KEY` dolu olmalı.
- **Yapılmayanlar:** randevu iptali/erteleme (Randevularım linki verilir); ödeme alma; sesli/görsel mesajlar (metin olmayan mesaja kısa "yazılı mesaj gönder" yanıtı); platform numarası; esnafın WhatsApp Business uygulamasından elle yazdığını algılama (coexistence "echo" olayları, doğrulanacak).

## Review Focus

1. **Meta aynı mesajı iki kez gönderir:** İkinci teslimat ikinci yanıt ve ikinci randevu üretmemeli. Test: Task 1 `ignores a message delivered twice` (`wa_message_id` benzersiz).
2. **Müşteri modele talimat yazar ("başka müşterinin randevularını göster", "ödemeli hizmeti ödemesiz kaydet"):** Araçlar yalnızca yazan numaranın verisini döndürür; ödemeli hizmette randevu açılmaz. Test: Task 2 `books only for the writer and never a paid service`.
3. **Model onay almadan randevu açar ya da saat dolmuştur:** `SlotTaken`/`SlotNotOffered` araç hatası olarak döner, randevu açılmaz, model başka saat önerir. Test: Task 2 `returns a taken slot to the model as an error`.
4. **Yapay zekâ kapalı / paket düşmüş / numara kopuk:** Mesaj saklanmaz, yanıt gitmez. Test: Task 1 `stays silent below Profesyonel or when turned off`.
5. **Sınırsız döngü ya da maliyet:** 6 araç turunda biter, günlük sınırda susar ve esnafa bırakır. Test: Task 2 `stops after six tool rounds`, `hands off after the daily limit`.

---

### Task 1: Gelen mesajlar ve ayar

**Files:**
- Create: `database/migrations/2026_12_03_000001_create_assistant_tables.php`, `app/Models/AiConversation.php`, `app/Models/AiMessage.php`, `app/Assistant/ReceiveCustomerMessage.php`, `app/Assistant/AnswerCustomerJob.php` (Task 2'de doldurulur; burada yalnızca kuyruğa girmesi test edilir), `lang/tr/assistant.php`, `lang/en/assistant.php`
- Modify: `app/WhatsApp/WhatsAppGateway.php` (+`sendText`), `app/WhatsApp/CloudApiGateway.php`, `app/WhatsApp/FakeWhatsApp.php`, `app/WhatsApp/HandleWebhook.php` (`messages` alanında gelen mesajlar), `app/Filament/Esnaf/Pages/WhatsAppSettings.php` (yapay zekâ anahtarı), `app/Models/WhatsAppConnection.php`
- Test: `tests/Feature/AssistantInboxTest.php`, `tests/Feature/CloudApiGatewayTest.php`

**Interfaces:**
- Produces: `whatsapp_connections.ai_enabled` (bool, varsayılan false). Tablo `ai_conversations`: `tenant_id`, `phone` (E.164), `paused_until`, `last_inbound_at`, zaman damgaları, `unique(tenant_id, phone)`, `unique(tenant_id, id)`. Tablo `ai_messages`: `tenant_id`, `ai_conversation_id` (bileşik FK), `wa_message_id` (nullable, `unique(tenant_id, wa_message_id)`), `role` (`customer|assistant`, CHECK), `body` (text, şifreli), `created_at`.
- Produces: `WhatsAppGateway::sendText(string $phoneNumberId, string $token, string $to, string $body): string` (POST `/{phoneNumberId}/messages`, `type: text`, `text.body`, `text.preview_url: true`).
- Produces: `ReceiveCustomerMessage::handle(WhatsAppConnection $c, Tenant $t, string $from, string $waMessageId, ?string $text): void`: koşullar (`Feature::AiWhatsappBooking`, `ai_enabled`, bağlı) sağlanmazsa hiçbir şey yapmaz; konuşmayı bulur/açar, mesajı yazar (tekrar teslimatta çık), `paused_until` geçmemişse `AnswerCustomerJob::dispatch($tenant->id, $message->id)`. `text === null` (metin olmayan mesaj) → saklanır, iş yine kuyruğa girer (Task 2 "yazılı gönder" der).
- Produces: `HandleWebhook` `messages` alanında `value.messages[]` için WABA id'si ile bağlantıyı bulur, `ReceiveCustomerMessage`'ı tenant içinde çağırır; `statuses` işlemesi aynen sürer.
- Produces: WhatsApp ayarlarında (yalnızca Profesyonel'de görünür) `Toggle ai_enabled` + yardım metni.

- [x] **Step 1: Failing tests** (`AssistantInboxTest`, `Queue::fake`): `it('stores a customer text and queues an answer')`; `it('ignores a message delivered twice')`; `it('stays silent below Profesyonel or when turned off')` (Standart → kayıt yok; `ai_enabled` false → kayıt yok; bağlantı kopuk → kayıt yok); `it('does not answer a paused conversation')` (mesaj saklanır, iş yok); `it('queues an answer for a non-text message too')`; `it('turns the assistant on from the WhatsApp page on Profesyonel only')`. `CloudApiGatewayTest`: `it('sends a free text message')`.
- [x] **Step 2:** → FAIL.
- [x] **Step 3:** Uygula.
- [x] **Step 4:** → PASS; tüm takım → PASS.
- [x] **Step 5:** Commit `feat: whatsapp gelen mesajlar ve yapay zekâ anahtarı`, push.

---

### Task 2: Randevu asistanı

**Files:**
- Create: `app/Assistant/AssistantModel.php`, `app/Assistant/AssistantTurn.php`, `app/Assistant/FakeAssistantModel.php`, `app/Assistant/BookingAssistant.php`, `app/Assistant/BookingTools.php`, `app/Assistant/SystemPrompt.php`, `app/Notifications/CustomerWrote.php`, `config/assistant.php`
- Modify: `app/Assistant/AnswerCustomerJob.php`, `app/Providers/AppServiceProvider.php` (sürücü), `lang/*/assistant.php`, `lang/*/panel.php` (bildirim başlığı)
- Test: `tests/Feature/BookingAssistantTest.php`

**Interfaces:**
- Produces: `AssistantTurn(string $stopReason, string $text, list<array{id: string, name: string, input: array}> $toolCalls, mixed $raw)`.
- Produces: `AssistantModel::turn(string $system, array $tools, array $transcript): AssistantTurn`. `$transcript` öğeleri: `['role' => 'customer'|'assistant', 'text' => string]`, `['role' => 'model', 'raw' => mixed]` (bu turun model yanıtı, olduğu gibi), `['role' => 'tool_results', 'results' => list<array{id, content: string, isError: bool}>]`.
- Produces: `FakeAssistantModel::script(array $turns)` (sırayla döndürülecek `AssistantTurn`'ler), `calls()`.
- Produces: `BookingTools::definitions(): array` (Claude araç tanımları, `strict: true`, `additionalProperties: false`) ve `BookingTools::run(string $name, array $input, AiConversation $c): array{content: string, isError: bool}`:
  - `find_free_times` `{service_id: int, date: "YYYY-MM-DD", staff_id: ?int}` → `AvailabilityService::slots` ile işletme saat diliminde `"HH:MM"` listesi (en fazla 24) ya da `none`.
  - `book_appointment` `{service_id, date, time: "HH:MM", staff_id: ?int, name: string, location: "in_person"|"online"}` → ödemeli hizmet → hata `payment_required` + sayfa linki; numara sınırı → `phone_limit`; `SlotTaken`/`SlotNotOffered` → hata; başarı → randevu özeti + Randevularım linki.
  - `my_appointments` `{}` → yazan numaranın gelecek randevuları (hizmet, gün saat) + Randevularım linki.
  - `hand_off` `{summary: string}` → konuşmayı 24 saat durdurur, sahibe `CustomerWrote` bildirimi.
- Produces: `SystemPrompt::for(Tenant $t, AiConversation $c): string`: işletme adı, bugünün tarihi ve saati (işletme saat diliminde), etkin randevulu hizmetler (`id`, ad, süre, fiyat `Money::format`, ödemeli mi, yer seçenekleri), personel (`id`, ad), sayfa linki, Randevularım linki, kurallar (önce saat öner, onay al, sonra kaydet; ödemeli hizmette link ver; bilmediğini uydurma; kısa yaz; tıbbi/hukuki tavsiye verme; esnafa bırak). Kararlı içerik önce, tarih/saat en sonda (önbellek).
- Produces: `BookingAssistant::answer(AiConversation $c): ?string`: geçmiş + son mesaj → en fazla `config('assistant.max_tool_rounds')` (6) tur → metin. Model `refusal` ya da tur sınırı → `assistant.fallback` metni + `hand_off`. Günlük sınır (`config('assistant.daily_replies')` = 40) aşıldıysa `null` (yanıt yok) + `hand_off` (günde bir kez).
- Produces: `AnswerCustomerJob(string $tenantId, int $messageId)`: tenant içinde; mesaj metin değilse `assistant.text_only`; değilse `BookingAssistant::answer`; yanıtı `ai_messages`'a `assistant` olarak yazar ve `sendText` ile gönderir. `WhatsAppError` → raporlanır (yeniden deneme 1).

- [x] **Step 1: Failing tests** (`BookingAssistantTest`, `FakeAssistantModel` + `FakeWhatsApp`):
  - `it('answers with free times and books after the customer confirms')`: tur 1 `find_free_times` → tur 2 metin; ikinci mesajda `book_appointment` → randevu `confirmed`, müşteri telefonu yazan numara, `sendText` metni modelin metni.
  - `it('books only for the writer and never a paid service')`: `book_appointment` ödemeli hizmet → araç sonucu `payment_required` + sayfa linki, randevu yok; `my_appointments` yalnızca yazanın randevularını döndürür.
  - `it('returns a taken slot to the model as an error')`.
  - `it('enforces the open bookings per phone limit')`.
  - `it('stops after six tool rounds')`: model hep araç çağırır → 6 tur, yedek metin, `hand_off`.
  - `it('hands off after the daily limit')`: 40 yanıt sonrası yanıt yok, konuşma durur, sahibe tek bildirim.
  - `it('asks for a written message when the customer sends a photo')`.
  - `it('puts no customer notes or other customers in the prompt')`: sistem metninde not içeriği ve başka müşterinin adı yok.
- [x] **Step 2:** → FAIL.
- [x] **Step 3:** Uygula. `config/assistant.php`: `driver` (`fake|claude`, env `ASSISTANT_DRIVER`, varsayılan `fake`), `model` (`claude-opus-5-5`), `effort` (`low`), `max_tokens` 4096, `max_tool_rounds` 6, `daily_replies` 40, `history` 20.
- [x] **Step 4:** → PASS; tüm takım → PASS.
- [x] **Step 5:** Commit `feat: whatsapp randevu asistanı`, push.

---

### Task 3: Claude sürücüsü, üretim ayarları, KVKK

**Files:**
- Modify: `composer.json`/`composer.lock` (`anthropic-ai/sdk`), `app/Providers/AppServiceProvider.php`, `app/Console/Commands/Preflight.php`, `routes/console.php` (`bukla:prune` → `ai_messages`), `.env.example` (`ASSISTANT_DRIVER`, `ANTHROPIC_API_KEY`), `docs/deploy/KURULUM.md`, `docs/superpowers/PROGRESS.md`, `docs/superpowers/kvkk-guvenlik-kontrol-listesi.md`
- Create: `app/Assistant/ClaudeAssistantModel.php`
- Test: `tests/Feature/ClaudeAssistantModelTest.php`, `tests/Feature/PreflightTest.php`, `tests/Feature/CustomerPrivacyTest.php` (prune)

**Interfaces:**
- Produces: `ClaudeAssistantModel` (`Anthropic\Client`): `$client->messages->create(model, maxTokens, system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]], tools, messages, outputConfig: ['effort' => 'low'])`; transcript → SDK mesajları (`customer` → `user`, `assistant` → `assistant` metin, `model` → `['role' => 'assistant', 'content' => $raw]`, `tool_results` → `user` içinde `tool_result` blokları, `toolUseID`); yanıttan `text` blokları ve `ToolUseBlock`'lar; `stopReason`. SDK istisnaları (`APIStatusException`, bağlantı) → `AssistantError` (iş yeniden dener).
- Testte HTTP sahte (SDK'nın HTTP istemcisi Laravel `Http` değil): SDK istemcisine sahte PSR-18 istemcisi ya da `baseUrl` ile `Http::fake` edilmiş yerel uç; hangisi SDK'da belgeliyse.

- [x] **Step 1:** `composer require anthropic-ai/sdk` (kullanıcı izni gerekir). Failing tests: `it('sends the system prompt cached, strict tools and low effort')`, `it('reads text and tool calls from the response')`, `it('maps the transcript to Claude messages')`; preflight `'fake assistant'`, `'no anthropic key'`; prune `it('prunes assistant messages past retention')`.
- [x] **Step 2:** → FAIL.
- [x] **Step 3:** Uygula; KURULUM'a `ASSISTANT_DRIVER=claude`, `ANTHROPIC_API_KEY`; KVKK listesine "Yapay zekâ: müşteri mesajları Anthropic'e (ABD) gider; aydınlatma metnine ve yurt dışı aktarım bildirimine eklenmeli (avukat)".
- [x] **Step 4:** → PASS; tüm takım → PASS.
- [x] **Step 5:** Commit `feat: claude sürücüsü, üretim ayarları`, push.

---

### Task 4: Faz kapısı

- [ ] `php artisan test` → tümü geçer; `vendor/bin/pint --test` temiz; bu plandaki kutular `[x]`.
- [ ] Son inceleme (tek, en yetenekli modelle), Critical/Important düzeltilir.
- [ ] `git tag faz-10-yapay-zeka-tamam` ve `git tag faz-10-tamam`, push; `PROGRESS.md` Faz 10 "tamamlandı", yol haritası güncellenir; kullanıcıya özet.
