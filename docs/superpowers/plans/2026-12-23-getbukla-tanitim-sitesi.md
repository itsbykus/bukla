# getbukla.com Tanıtım Sitesi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** `getbukla.com`'da Bukla'yı tanıtan, "yakında" diyen ve `esnafadi.bukla.app` adresini bekleme listesine ayıran küçük bir site; Belgeler, Destek ve Aydınlatma sayfalarıyla.

**Architecture:** Depoda bağımsız `site/` klasörü. Statik sayfalar küçük bir Node derleme betiğiyle `site/dist`'e üretilir ve Cloudflare Workers static assets ile sunulur. `/api/*` aynı Worker'da çalışır; kayıtlar D1'de, robot doğrulaması Turnstile ile.

**Tech Stack:** Cloudflare Workers + static assets, D1, Turnstile, TypeScript, Wrangler 4.x, Vitest 4 + `@cloudflare/vitest-plugin`, düz HTML/CSS/JS. Uygulama tarafı: Laravel + Pest (yalnızca yasaklı ad listesi).

**Spec:** `docs/superpowers/specs/2026-12-23-getbukla-tanitim-sitesi-design.md`

## Global Constraints

- Adres kuralı: `^[a-z0-9]+(?:-[a-z0-9]+)*$`, uzunluk 3–40, `SlugGenerator::RESERVED` listesi; site ve uygulama birebir aynı.
- Form yalnızca e-posta, ad ve KVKK onayı alır. IP, tarayıcı bilgisi, ad soyad, telefon saklanmaz; hız sınırı için yalnızca günlük tuzla karıştırılmış IP özeti, ertesi gün silinir.
- Site e-posta göndermez.
- Bir e-posta birden çok ad ayırabilir; ziyaretçi başına günde en fazla 3 ayırma; her gönderimde Turnstile.
- Sitede söz verilenler: ayrılan adres açılış e-postasından sonra 14 gün tutulur; "Fiyatlar açılışta duyurulacak"; açılış "2027'de".
- Veri sorumlusu: Mithat Kuş, 0537 568 86 89, `destek@bykus.tr` (KVKK başvuruları). Genel destek `destek@getbukla.com`.
- Yalnızca Türkçe. Marka kitabı: "sen" dili, düğmeler fiille başlar, emoji yok, ünlem en fazla bir. Renk/boşluk/köşe değerleri `tokens.css` değişkenleriyle; yazı tipleri kendi sunucumuzdan.
- Gizli değerler depoya girmez (`.dev.vars`, `.env` git dışı; adlar `.env.example`'da). `~/.secrets/anahtarlar.env` okunmaz, gerekenler komutla kopyalanır.
- Çerez ve analitik yok.

## Review Focus

- Büyük harf ya da boşluklu ad ("Kadir Berber", " kadir ") → küçük harfe çevrilip kırpılır; boşluk içeren ad "biçim" nedeniyle reddedilir, 500 vermez.
- Aynı ada aynı anda iki gönderim → biri 201, diğeri 409 `alinmis`; iki kayıt oluşmaz.
- Bozuk JSON gövde ya da eksik alan → 400, 500 değil.
- Turnstile sunucusuna ulaşılamazsa → 400 `robot` (kayıt açılmaz), Worker çökmez.
- JavaScript kapalı tarayıcı → form çalışmaz ama sayfa okunur; "Adresini ayırmak için JavaScript gerekli" notu `<noscript>` ile görünür.

---

### Task 1: Yasaklı ad listesi tek kaynakta

**Files:**
- Modify: `app/Tenancy/SlugGenerator.php` (RESERVED'e `sites`, `domains`, `bukla`, `getbukla`)
- Create: `site/src/slug-rules.json`
- Test: `tests/Feature/SiteSlugRulesTest.php`

**Interfaces:**
- Produces: `site/src/slug-rules.json` = `{ "pattern": "^[a-z0-9]+(?:-[a-z0-9]+)*$", "minLength": 3, "maxLength": 40, "reserved": [...] }` (reserved, `SlugGenerator::RESERVED` ile aynı sırada).

- [x] **Step 1: Failing test** `it('keeps the site slug rules equal to the app')`: JSON'u okur; `reserved` === `SlugGenerator::RESERVED`, `minLength` === `SlugGenerator::MIN_LENGTH`, `maxLength` === `SlugGenerator::MAX_LENGTH`, `'/'.$pattern.'/'` === `SlugGenerator::PATTERN`; ayrıca `expect(SlugGenerator::RESERVED)->toContain('sites', 'domains', 'bukla', 'getbukla')`.
- [x] **Step 2:** `php artisan test tests/Feature/SiteSlugRulesTest.php` → FAIL (dosya yok).
- [x] **Step 3:** RESERVED'e dört adı ekle ("our own routes" grubunun sonuna, yorumla); JSON'u yaz.
- [x] **Step 4:** Test ve `tests/Feature/*Slug*` → PASS.
- [x] **Step 5:** Commit `feat: tanıtım sitesi için yasaklı ad listesi tek kaynakta`.

### Task 2: Site iskeleti ve ad denetimi

**Files:**
- Create: `site/package.json`, `site/tsconfig.json`, `site/wrangler.jsonc`, `site/vitest.config.ts`, `site/.gitignore` (`node_modules`, `dist`, `.wrangler`, `.dev.vars`, `.env`), `site/src/slug.ts`
- Test: `site/test/slug.test.ts`

**Interfaces:**
- Produces: `checkSlug(raw: string): { ok: true; slug: string } | { ok: false; reason: 'bicim' | 'uzunluk' | 'yasakli' }` (önce `trim().toLowerCase()`; sıra: uzunluk, biçim, yasaklı).
- Produces: `package.json` betikleri `build`, `test`, `dev`, `deploy` (`deploy` = build + `wrangler deploy`).
- `wrangler.jsonc`: `name: "getbukla"`, `main: "src/index.ts"`, `compatibility_date` bugünün tarihi, `assets: { directory: "./dist", binding: "ASSETS", run_worker_first: ["/api/*"], not_found_handling: "404-page" }`, `d1_databases: [{ binding: "DB", database_name: "getbukla", database_id: "<Task 5'te>", migrations_dir: "migrations" }]`, `triggers.crons: ["17 3 * * *"]`, `vars: { TURNSTILE_SITE_KEY: "<Task 5'te>" }`.

- [x] **Step 1: Failing tests:** `"Kadir-Berber "` → `{ok:true, slug:'kadir-berber'}`; `"ab"` → `uzunluk`; 41 karakter → `uzunluk`; `"kadir berber"`, `"-kadir"`, `"kadir--berber"`, `"kadır"` → `bicim`; `"admin"`, `"www"`, `"sites"` → `yasakli`; 40 karakterlik geçerli ad → ok.
- [x] **Step 2:** `cd site && npm install && npm test` → FAIL.
- [x] **Step 3:** `checkSlug` (`slug-rules.json`'dan okur).
- [x] **Step 4:** `npm test` → PASS.
- [x] **Step 5:** Commit `feat(site): iskelet ve adres denetimi`.

### Task 3: Bekleme listesi API'si (D1 + Turnstile + günlük sınır)

**Files:**
- Create: `site/migrations/0001_init.sql`, `site/src/index.ts`, `site/src/api.ts`, `site/src/turnstile.ts`, `site/src/limit.ts`, `site/test/apply-migrations.ts`
- Test: `site/test/api.test.ts`, `site/test/turnstile.test.ts`

**Interfaces:**
- Consumes: `checkSlug` (Task 2).
- Produces:
  - SQL: `reservations(id INTEGER PRIMARY KEY, slug TEXT NOT NULL UNIQUE, email TEXT NOT NULL, consent_version TEXT NOT NULL, consented_at TEXT NOT NULL, created_at TEXT NOT NULL)`, `CREATE INDEX reservations_email ON reservations(email)`; `rate_hits(day TEXT NOT NULL, ip_hash TEXT NOT NULL)`, `CREATE INDEX rate_hits_day_ip ON rate_hits(day, ip_hash)`.
  - `GET /api/adres/:ad` → 200 `{ durum: 'uygun' | 'gecersiz' | 'alinmis', neden?: 'bicim' | 'uzunluk' | 'yasakli' }`.
  - `POST /api/bekleme` gövde `{ ad: string, eposta: string, onay: boolean, turnstile: string }` → 201 `{ ad, adres: '<ad>.bukla.app' }` | 400 `{ hata: 'gecersiz_ad' | 'gecersiz_eposta' | 'onay_yok' | 'robot' | 'bozuk_istek' }` | 409 `{ hata: 'alinmis' }` | 429 `{ hata: 'sinir' }`. Denetim sırası: gövde, ad, e-posta, onay, Turnstile, sınır, ekleme.
  - `verifyTurnstile(token: string, secret: string, ip: string | null): Promise<boolean>`: `POST https://challenges.cloudflare.com/turnstile/v0/siteverify` (`secret`, `response`, `remoteip`); ağ hatası ya da `success !== true` → `false`.
  - `underDailyLimit(db: D1Database, ip: string, salt: string, now: Date): Promise<boolean>` (bugün < 3 ise true) ve `recordHit(...)`; özet = SHA-256(`salt|YYYY-MM-DD|ip`) hex. Yalnızca başarılı ayırmada `recordHit`.
  - `scheduled`: `DELETE FROM rate_hits WHERE day < <bugün>`.
  - Env: `DB`, `ASSETS`, `TURNSTILE_SECRET` (secret), `RATE_SALT` (secret), `TURNSTILE_SITE_KEY` (var). `CONSENT_VERSION = '2026-12-23'` sabiti `api.ts`'te.
  - E-posta denetimi: kırp, küçük harf, en fazla 254 karakter, `^[^\s@]+@[^\s@]+\.[^\s@]+$`.

- [x] **Step 1: Failing tests** (`exports.default.fetch`, Turnstile için `vi.spyOn(globalThis, 'fetch')`):
  - `adres`: `kadirberber` → uygun; `admin` → gecersiz/yasakli; kayıt sonrası → alinmis; `KadirBerber` → aynı sonuç (küçük harf).
  - `bekleme`: geçerli → 201, `adres === 'kadirberber.bukla.app'`, satırda e-posta küçük harf ve `consent_version === '2026-12-23'`; aynı ad tekrar → 409; `onay:false` → 400 onay_yok; `eposta:'x'` → 400 gecersiz_eposta; bozuk JSON → 400 bozuk_istek; Turnstile `success:false` → 400 robot ve satır yok; Turnstile fetch reddi (throw) → 400 robot; aynı IP (`CF-Connecting-IP`) 4. başarılı ayırma → 429; `Promise.all` ile aynı ada iki istek → durumlar `[201, 409]` (sırasız).
  - `scheduled` dünkü `rate_hits` satırını siler, bugününkünü bırakır.
  - `rate_hits`'te düz IP yok (`ip_hash` 64 hex, IP'yi içermez).
- [x] **Step 2:** `npm test` → FAIL.
- [x] **Step 3:** Uygula. 409 için `UNIQUE constraint failed` yakalanır (önce SELECT değil; yarışı veritabanı çözer).
- [x] **Step 4:** `npm test` → PASS.
- [x] **Step 5:** Commit `feat(site): bekleme listesi API'si`.

### Task 4: Sayfalar ve form

**Files:**
- Create: `site/scripts/build.mjs`, `site/pages/_layout.html`, `site/pages/index.html`, `site/pages/belgeler/index.html`, `site/pages/belgeler/{sayfani-ac,hizmet-ve-fiyat,randevular,odeme-al,whatsapp,alan-adi}.html`, `site/pages/destek.html`, `site/pages/aydinlatma.html`, `site/pages/404.html`, `site/static/site.css`, `site/static/form.js`, `site/static/favicon.svg`
- Test: `site/test/build.test.ts`

**Interfaces:**
- Consumes: API sözleşmesi (Task 3), `TURNSTILE_SITE_KEY` derlemede `wrangler.jsonc`'den okunur ve sayfaya yazılır.
- Produces: `dist/` (`index.html`, `belgeler/index.html`, `belgeler/<rehber>/index.html`, `destek/index.html`, `aydinlatma/index.html`, `404.html`, `assets/`). `build.mjs`: her sayfayı `_layout.html`'in `{{icerik}}`, `{{baslik}}`, `{{aciklama}}` yerlerine koyar; `docs/brand/tokens.css`'i ve `public/fonts/{bricolage-grotesque,plus-jakarta-sans}`'ı `dist/assets/`'e kopyalar; `docs/brand/logos/` işaretini kullanır.

- [x] **Step 1: Failing test** (`build.mjs` çalıştırılır, sonra): her sayfa var; her sayfada `<html lang="tr">`, üst menüde `/belgeler/`, `/destek/`, `https://github.com/itsbykus/bukla`, alt bilgide `/aydinlatma/`; `index.html` "Linkini paylaş, gerisi Bukla'da." ve "2027" içerir; `destek` "Fiyatlar açılışta duyurulacak", "14 gün", `destek@getbukla.com`, `destek@bykus.tr` içerir; `aydinlatma` "Mithat Kuş", "0537 568 86 89", "destek@bykus.tr", "Cloudflare" içerir; hiçbir çıktıda `fonts.googleapis`, `{{` ya da emoji aralığı (`/\p{Extended_Pictographic}/u`) yok; `site.css`'te `#` ile başlayan renk yok (değerler `var(--…)`).
- [x] **Step 2:** `npm test` → FAIL.
- [x] **Step 3:** Sayfaları yaz. Ana sayfa: başlık, "Yakında" rozeti, form (ad alanı `.bukla.app` son ekiyle, e-posta, onay kutusu + aydınlatma linki, Turnstile, "Adresimi ayır" düğmesi, `<noscript>` notu), "Neler var" (README gruplarının esnaf dili), "Nasıl çalışır" (3 adım), açık kaynak bölümü. `form.js`: yazarken 300 ms gecikmeyle `/api/adres`, durumu metinle ve `aria-live="polite"` ile gösterir; gönderimde hataları marka diliyle gösterir ("Bu adres az önce alındı, başka bir ad seç."); başarıda "Adresin ayrıldı: `<adres>`. Bukla 2027'de açılınca sana e-posta göndereceğiz; 14 gün içinde kayıt olursan adres senin." Rehber içerikleri spec §3–§13 ve uygulamadaki gerçek akıştan, başta "Bukla açılınca böyle çalışacak" notu. Aydınlatma: veri sorumlusu, amaç, veriler (e-posta, ad, onay zamanı; IP özeti 1 gün), hukuki sebep (açık rıza), yurt dışı aktarım (Cloudflare, ABD), saklama (açılış e-postasından 14 gün sonra; kayıt olanınki uygulamaya geçer), haklar (KVKK m.11), başvuru `destek@bykus.tr`, "Taslak" notu yok (kullanıcı yayın kararı verdi) ama sürüm tarihi `2026-12-23`.
- [x] **Step 4:** `npm test` → PASS; `npx wrangler dev` ile tarayıcıda ana sayfa, form (Turnstile test anahtarı `1x00000000000000000000AA` / gizli `1x0000000000000000000000000000000AA`) ve 404 elle denenir.
- [x] **Step 5:** Commit `feat(site): sayfalar ve adres ayırma formu`.

### Task 5: Cloudflare kurulumu ve yayın

**Files:**
- Modify: `site/wrangler.jsonc` (`database_id`, `TURNSTILE_SITE_KEY`), `.env.example` (site için `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID` adları)

- [x] **Step 1:** Kimlik: `grep '^CLOUDFLARE_' ~/.secrets/anahtarlar.env >> site/.env` (değer yazdırılmaz). Engellenirse kullanıcıdan bu komutu kendisinin çalıştırması istenir. `npx wrangler whoami` → hesap görünür.
- [x] **Step 2:** `npx wrangler d1 create getbukla` → `database_id` `wrangler.jsonc`'ye; `npx wrangler d1 migrations apply getbukla --remote` → 0001 uygulandı.
- [x] **Step 3:** Turnstile widget'ı (API ya da panel; alan adları `getbukla.com`), site anahtarı `vars`'a; `npx wrangler secret put TURNSTILE_SECRET` ve `RATE_SALT` (rastgele 32 bayt, ekrana yazılmadan üretilip borulanır).
- [x] **Step 4:** `npm run deploy`; Worker'a özel alan adı `getbukla.com` (`routes: [{ pattern: "getbukla.com", custom_domain: true }]`); `www.getbukla.com` → `https://getbukla.com` 301 (Redirect Rule); `bukla.app` ve `www.bukla.app` → `https://getbukla.com` 302 (Redirect Rule; `bukla.app` zonunda DNS kaydı gerekirse proxied `AAAA 100::`).
- [ ] **Step 5 (hedef adres doğrulaması bekliyor):** Email Routing: `getbukla.com`'da etkinleştir, `destek@getbukla.com` → `destek@bykus.tr` (hedef adres doğrulama e-postasını kullanıcı onaylar).
- [x] **Step 6: Doğrulama:** `curl -sI https://getbukla.com` 200; `/belgeler/`, `/destek/`, `/aydinlatma/`, olmayan sayfa 404; `curl https://getbukla.com/api/adres/admin` → `gecersiz`; `curl -sI https://bukla.app` 302 → getbukla.com; tarayıcıda gerçek bir ayırma yapılır ve `npx wrangler d1 execute getbukla --remote --command "select slug from reservations"` ile görülür, sonra o deneme satırı silinir.
- [x] **Step 7:** Yetki yetmeyen her adım kullanıcıya panel adımı olarak yazılır. Commit `chore(site): cloudflare kurulumu`.

### Task 6: Belgeler ve devir notları

**Files:**
- Modify: `docs/superpowers/PROGRESS.md`, `docs/superpowers/plans/2026-11-26-faz-12-canliya-cikis.md`, `README.md`, `site/README.md` (yeni: yerelde çalıştırma, test, yayın, gizli değer adları)

- [x] **Step 1:** Faz 12 planına görev: D1'den ayırmaları dışa aktar (`wrangler d1 export`), Postgres `slug_reservations`; kayıt formu ayrılmış adı yalnızca aynı e-postaya verir; açılış e-postası; 14 gün sonra serbest bırak; `bukla.app` yönlendirme kuralını sil; aydınlatma metnini şirket bilgileriyle güncelle.
- [x] **Step 2:** PROGRESS: tanıtım sitesi notu (canlı adres, D1 adı, kayıt silme yolu, Kullanıcının işleri'ne "avukat: bekleme listesi aydınlatma metni" ve "KVKK: yurt dışı aktarım (Cloudflare)").
- [x] **Step 3:** README'ye `getbukla.com` linki.
- [x] **Step 4:** Uygulama testleri (`php artisan test --parallel`) ve site testleri geçer; commit `docs: tanıtım sitesi devir notları`; `git push origin main`.
