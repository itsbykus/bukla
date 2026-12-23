# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Ara iş tamamlandı (2026-12-23):** getbukla.com tanıtım sitesi yayında (plan `docs/superpowers/plans/2026-12-23-getbukla-tanitim-sitesi.md`). D1 `getbukla`, Turnstile widget "getbukla.com", `bukla.app` → getbukla.com 302, `destek@getbukla.com` → `destek@bykus.tr` (Email Routing). Ertelenen küçükler aşağıda "Notlar"da.

- **Aktif faz:** Faz 12 (canlıya çıkış) — planlandı, şirket kurulunca başlar. Faz 11 tamamlandı (2026-11-26, etiket faz-11-tamam).
- **Faz durumu:** Kod tarafı tamam. Canlıya çıkış ve dış hesaplarla doğrulamalar kullanıcı işlerinde (aşağıda) ve "Notlar"da listeli.
- **Aktif plan dosyası:** docs/superpowers/plans/2026-11-26-faz-12-canliya-cikis.md (başlamadı)
- **Son tamamlanan görev:** Faz 11 Task 8 (faz kapısı)
- **Sıradaki adım:** Kullanıcı şirket kurulduğunu ve ön koşulları söyleyince Faz 12 Task 0. Ön koşul tablosu planda; her görev kendi ön koşulu tamamsa başlar.
- **Son commit:** `git log -1` (faz-11-tamam)
- **Uygulama yöntemi:** Native; ledger'lar silindi, kararlar aşağıda "Notlar"da
- **Depo:** https://github.com/itsbykus/bukla (herkese açık, MIT; eski özel depo https://github.com/ornek-hesap/Bukla). Her commit `main`e push edilir; GitHub Actions testleri, imajı ve yedek denemesini çalıştırır. Deploy, depoda `COOLIFY_WEBHOOK_URL` değişkeni ve `COOLIFY_TOKEN` sırrı tanımlanınca kendiliğinden açılır.

## Fazlar

| Faz | Durum | Etiket |
|---|---|---|
| 1 Temel | tamamlandı | faz-01-tamam |
| 2 Esnaf sayfası + randevu motoru | tamamlandı | faz-02-tamam |
| 3 Ödeme | tamamlandı (sandbox doğrulaması açık) | faz-03-tamam |
| 4 Müşteri akışı | tamamlandı | faz-04-tamam |
| 5 WhatsApp | tamamlandı (Meta doğrulaması açık) | faz-05-tamam |
| 6 Esnaf paneli tamamı | tamamlandı (gerçek telefonda push denemesi açık) | faz-06-tamam |
| 7 Standart/Pro özellikleri | tamamlandı (Google, gerçek alan adı ve kendi iyzico anahtarlarıyla deneme açık) | faz-07-tamam |
| 8 KVKK, yasal, güvenlik | tamamlandı (yasal metinler taslak, avukat onayı açık) | faz-08-tamam |
| 9 MVP yayını (yayın hazırlığı) | tamamlandı (sunucu kurulumu ve canlı açılış şirketten sonra, KURULUM.md) | v1.0.0, faz-09-tamam |
| 10 MVP sonrası | tamamlandı (EN dili, PayTR, e-arşiv, yapay zekâ WhatsApp; dış hesaplarla doğrulamalar açık) | faz-10-tamam (+ kalem etiketleri) |
| 11 Ertelenen küçük işler | tamamlandı | faz-11-tamam |
| 12 Canlıya çıkış | planlandı (şirket kurulunca) | — |

## Kullanıcının işleri (şirket kurulduktan sonra; geliştirme iyzico sandbox + Meta test uygulamasıyla ilerler)

- [ ] Meta Business doğrulaması + Tech Provider başvurusu
- [ ] Meta uygulaması (Faz 5 doğrulaması için): WhatsApp ürünü, Embedded Signup yapılandırması (config_id), platform numarası + system user token, webhook adresi `/webhooks/whatsapp`. Anahtarlar.env'ye: WHATSAPP_APP_ID, WHATSAPP_APP_SECRET, WHATSAPP_CONFIG_ID, WHATSAPP_WEBHOOK_VERIFY_TOKEN, WHATSAPP_PLATFORM_WABA_ID, WHATSAPP_PLATFORM_PHONE_NUMBER_ID, WHATSAPP_PLATFORM_TOKEN
- [ ] iyzico pazaryeri başvurusu ve sorular (bireysel alt üye, tekrarlı çekim, oranlar)
- [ ] iyzico sandbox hesabı + IYZICO_API_KEY / IYZICO_SECRET_KEY / IYZICO_MERCHANT_ID anahtarlar.env'ye (Faz 3 Task 11 için; pazaryeri + Abonelik eklentisi açık olmalı)
- [ ] Marka adı + alan adı
- [ ] Avukat: yasal metinlerin İngilizce çevirisi gerekirse (şimdilik EN sayfada Türkçe metin "yalnızca Türkçe" notuyla gösteriliyor)
- [ ] Avukat: Faz 8'de yazılan taslak metinlerin kontrolü (`resources/views/legal/tr/tr/`, sorular `docs/superpowers/kvkk-guvenlik-kontrol-listesi.md`'de); üyelik (aylık yenilenen) maddesi de
- [ ] KVKK: yurt dışı aktarım için standart sözleşme + 5 iş günü içinde Kurul'a bildirim, VERBİS; ETBİS (şirket kurulunca)
- [ ] Google Cloud: OAuth istemcisi (yönlendirme adresi `/panel/google/donus`), takvim kapsamları için Google uygulama doğrulaması (hassas kapsam, haftalar sürebilir). Anahtarlar.env'ye: GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET
- [ ] iyzico'ya sor: pazaryerinde kayıtlı kartla alt üye kırılımlı tekrarlı çekim (üyelik otomatik tahsilatı için)
- [ ] Paraşüt geliştirici uygulaması (devhub.parasut.com): confidential istemci, yönlendirme adresi `/panel/parasut/donus`, önce staging'de (`id-staging.parasut.com`, e-belgeler "Dummy Integration" ile GİB'e gitmez) dene. Anahtarlar.env'ye: PARASUT_CLIENT_ID, PARASUT_CLIENT_SECRET
- [ ] Anthropic API anahtarı (yapay zekâ ile WhatsApp randevusu, Faz 10): Anthropic Console'da hesap + faturalandırma; anahtarlar.env'ye ANTHROPIC_API_KEY. Avukat: aydınlatma metnine yapay zekâ ve Anthropic (ABD) alıcısı
- [ ] Avukat: getbukla.com bekleme listesi aydınlatma metni (`site/pages/aydinlatma.html`, açık rıza ve yurt dışı aktarım dili)
- [ ] KVKK: bekleme listesi verisi Cloudflare'de (ABD) — yurt dışı aktarım bildirimi/standart sözleşme gerekip gerekmediği
- [ ] Yayın (Faz 9 rehberi `docs/deploy/KURULUM.md`): Hetzner 2 sunucu + Storage Box + Object Storage, Coolify (Caddy), DNS (`bukla.app`, `*.bukla.app`, `getbukla.com`), Google Workspace e-posta + uygulama parolası, GlitchTip; ardından açılış kontrol listesi (§9)

## Notlar / yarım kalanlar

- Faz 9 açık iş: imajlar, yedek ve CI yalnızca GitHub Actions'ta denendi (yerelde Docker yok). Canlıda ilk kez denenecekler: Coolify Caddy on-demand TLS etiketleri, Storage Box SFTP (known_hosts), S3 yedek reposu, Coolify deploy webhook'u. Ertelenen küçükler: taban imaj etiketi sabitlenmedi (`serversideup/php:8.4-fpm-nginx`, şu an v5.2.2; CI yakalar); `LEGAL_DRAFT` kapısı canlı denemeleri bekletir (KURULUM'da `APP_ENV=staging` notu); `archive-push-queue-max` yok (uzun repo kesintisinde WAL diski doldurur). `v1.0.0` son inceleme düzeltmelerinden önceki commit'te (43abbdb).
- Faz 3 açık iş: iyzico sandbox doğrulaması yapılmadı (anahtar yok). Doğrulanacaklar: form sonucunda paymentTransactionId, reddedilen kartın yanıt biçimi, onaylanmış kalemin iadesi, iyziCommissionFee birimi, abonelik eklentisi + fiyat planı fiyat biçimi + abonelik yanıt biçimi, aynı üründe paket değiştirme, yeniden denemenin aynı orderReferenceCode'u kullanması, iyzico form JS'inin pencere içinde çalışması.
- iyzico belgeleri (2026-11-23, docs.iyzico.com): Abonelik ve Kart Saklama aynı hesapta birlikte kullanılamaz; bu yüzden üyelikler aylık yenileme linkiyle tahsil edilir (Faz 7). iyzico'ya sorulacak: pazaryerinde kayıtlı kartla (cardUserKey/cardToken) alt üye kırılımlı çekim mümkün mü, ayrı bir hesapla mı? Sandbox'ta doğrulanacak: pazaryeri olmayan (esnafın kendi) hesapta ödeme formunda sepet kalemi alanları, BIN sorgusunun yanlış anahtara verdiği hata biçimi.
- Faz 10 PayTR ertelenen küçükler: aynı sağlayıcıyla farklı mağazaya geçince eski siparişlerin iadesi yeni anahtarlarla denenir (satır başına anahtar değişiminde yeni satır gerekir); kötü hash'te PayTR sonsuz dener; 000001 geçişinin down()'ı iki satırlı işletmede çalışmaz; `Tenant::paymentAccount()` hâlâ hasOne.
- Faz 10 e-arşiv ertelenen küçükler: fatura açma ödeme işleminin içinde (hata olursa ödeme geri alınır); bağlantı kopukken PDF "hazır değil" der; mesajsız iş hatası yalnızca `job_error`; kısmen iade edilmiş siparişe elle kesilen fatura tam tutarla kesilir.
- Faz 10 e-arşiv açık iş (Paraşüt staging'de doğrulanacak): `unit_price` KDV hariç mi (kod öyle varsayıyor, 4 ondalık); `POST /e_archives`'te `relationships.sales_invoice` (kılavuz) ile şemadaki boş `relationships` çelişkisi; `internet_sale` alanlarının zorunluluğu ve değerleri; tekrar kullanılan dış referans anahtarında 422 yanıtındaki `meta.sales_invoice_id`'nin yeri; Paraşüt'ün e-arşivi müşteriye e-postayla kendisi gönderip göndermediği; 11111111111 ile kişi kaydı; `GET /me` yanıtında şirket adının `included` içinde gelmesi; birden çok şirketi olan kullanıcıda ilk aktif şirketin seçilmesi. KDV yuvarlaması: net fiyatı ...5 ile biten bir tutarla (ör. ₺999,99, %20 → net 833,325) faturanın toplamı müşterinin ödediğine eşit mi.
- Faz 10 PayTR açık iş (gerçek PayTR test mağazasıyla doğrulanacak): iFrame'in ok/fail yönlendirmesi iFrame içinde mi üst pencerede mi; Durum Sorgu tutar biçimi ("10,8" mi "10.80" mi) ve `test_mode`/`returns` alanları; uydurma sipariş no ile 004 dönmesi (anahtar doğrulama); iade yanıtında `reference_no`; Bildirim URL'inin esnaf panelinde https ile girilmesi.
- Faz 3 ertelenen küçükler: ledger'daki "minor (deferred)" satırları (M1, M2, M4, M5, M7, M8, M10).
- Karar bekleyen: küçük kaporalarda Profesyonel paketin %3 kesintisi iyzico ücretinin (~%2,99 + ₺0,25) altında kalabilir.
- Faz 4 sonrası inceleme (2026-11-23): 1 (proxy) ve 2 (paket geçerliliği randevu gününe göre) düzeltildi (49a0534, etiketten sonra). Açık: 3 (tür → özellik eşlemesi üç yerde, Faz 7'de birleştir). 4 kapandı.
- Faz 4 ertelenen küçükler: ledger'daki "Final: minor (deferred)" satırları (sonuç sayfasında paket bilgisi, formda "Hizmet adı" etiketi; erteleme ve bozuk tarih Faz 11'de kapandı).
- **Yerel veritabanı sıfırlandı (2026-11-23, Faz 4 Task 3):** `migrate:fresh --env=testing` `.env.testing` olmadığı için geliştirme veritabanında çalıştı. Superadmin hesabı ve Faz 3 deneme verisi gitti. Yeniden açmak için: `php artisan bukla:make-superadmin`. Yerelde şimdi planlar ve deneme esnafı var: `kadirberber`, giriş `kadir@example.test` / `deneme-1234` (yalnızca yerel). Kural: test veritabanı için `--env=testing` kullanma; testler phpunit.xml ile `platform_test`'e gider.
- OTP sürücüsü yerelde `log` (kod `storage/logs/laravel.log`'da); canlıda `OTP_DRIVER=whatsapp`. WhatsApp sürücüsü yerelde `fake` (panelde "Deneme bağlantısı kur").
- Faz 5 açık iş: Meta doğrulaması yapılmadı (uygulama yok). Doğrulanacaklar `bukla:whatsapp-smoke` çıktısında listeli: coexistence olayında phone_number_id, güncel Graph sürümü, şablon gövdesinde URL, "şablon zaten var" hata kodu, bağlantıyı koparan hata kodları, account_update olay adları, dil kodu `en` (ya da `en_US`) kabul ediliyor mu, şablon olayı `message_template_language` alanını gönderiyor mu (Faz 10 EN).
- Faz 5 ertelenen küçükler: ledger'daki "Final: minor (deferred)" satırları (hatırlatma penceresinde alınan randevuya hemen hatırlatma, EN şablon metinleri yok, webhook istek sınırı, superadmin sütunu satır başına sorgu).

- Faz 8 açık iş: yasal metinler taslak (avukat). Şirket bilgileri yer tutucu (`LEGAL_COMPANY_*`). Ertelenen küçükler yol haritasında "Faz 8'den sonraki fazlara devredilenler".
- Faz 8 yerel not: deneme superadmin hesabı `admin@example.test` / `deneme-1234`, 2FA anahtarı `JBSWY3DPEHPK3PXP` (kod: `php -r 'require "vendor/autoload.php"; echo (new PragmaRX\Google2FA\Google2FA)->getCurrentOtp("JBSWY3DPEHPK3PXP");'`). kadirberber'de ödeme bilgisi olduğu için `kadir@example.test` artık girişte 2FA kurmak zorunda (yeni kural); panele superadmin'den "Gözünden bak" ile de girilebilir. Deneme verisi: Ali Veli için açık KVKK silme talebi (paketi olduğu için silinemiyor), bir destek talebi.
- Faz 7 açık iş: Google Takvim (gerçek API), kendi alan adında gerçek DNS + sertifika, esnafın gerçek iyzico anahtarları denenmedi; hepsi sahte sürücülerle ve testlerle doğrulandı. Ayrıntı: yol haritasında "Faz 7'den sonraki fazlara devredilenler".
- Faz 7 yerel not: deneme verisi: kadirberber'de üyelik ("Aylık sınırsız kesim") ve doğrulanmış sayılan `kadirberber.example.com`; ayse-guzellik Profesyonel'e alındı, sahte kendi iyzico hesabı ve sahte Google bağlantısı var.
- Faz 6 açık iş: push bildiriminin ekranda görünmesi otomasyon tarayıcısında denenemedi (headless Chromium FCM almıyor). Sunucu tarafı denendi: abonelik kaydı, FCM'e gönderim, süresi dolmuş aboneliğin silinmesi. Gerçek telefonda denenecek (Faz 9).
- Faz 6 yerel not: Windows PHP'de `OPENSSL_CONF` tanımlı değil; VAPID ve push şifrelemesi için testler bu değişkenle çalışır (CLAUDE.md'de). Yerelde VAPID anahtarları üretildi (`.env`).
- Faz 6 yerel not: deneme verisine personel hesabı eklendi: `mehmet@example.test` / `deneme-1234` (kadirberber, personel). Yeni deneme işletmeleri: `ayse-guzellik`, `deneme-studyo` (giriş `ayse@example.test` / `deneme-1234-x`).

- Faz 2 sonrası ekler (kullanıcı kararı 2026-11-22): randevu kötüye kullanım sınırları işletme ayarı oldu (59a6203); esnaf tema rengi listesi Claude tarafından belirlendi (tokens.json color.tenantThemes, 8 renk) ve Sayfam'a eklendi.
- Superadmin hesabı açılmıştı; yerel veritabanı sıfırlandığı için yeniden açılmalı (yukarıya bak). İlk girişte MFA kurulacak.

- Faz 10 EN (2026-11-25): panel dili profilde, sayfa dili Sayfam'da. Müşteriye giden her şey işletmenin dilinde, panel bildirimleri alıcının dilinde. WhatsApp şablon durumları dil başına saklanıyor (`ad:dil`). Platform şablonları her dilde oluşturuluyor. Önceden kalma bir hata da düzeltildi: Türkçe doğrulama metinleri yoktu, form hatalarında `validation.required` görünüyordu.
- Faz 10 EN ertelenen küçükler: WhatsApp ayarlarındaki şablon önizlemesi panel dilinde (sayfa dilinde olmalı); ödeme sözleşmesi onayında EN sayfada "yalnızca Türkçe" notu yok (`ConsentDocuments` 'tr' sabit); TR ve EN şablon gövdeleri değişkenle bitiyor, Meta reddedebilir (ilk canlı şablonda doğrula); `SyncTemplates` eski durumları geri yazabiliyor (önceden vardı, webhook APPROVED'u PENDING ezebilir); dil değişiminden hemen önce kuyruğa giren mesaj eski dilin parametreleriyle yeni dil koduyla gidebilir.
- Faz 10 EN kararları: superadmin "Gözünden bak"ta paneli sahibin dilinde görür; tutar biçimi her dilde "₺450" (EN'de "₺1,234.56"); giriş ekranında dil seçimi yok; eski (dilsiz) şablon durum anahtarları için veri geçişi yapılmadı (canlıda veri yok).
- Faz 10 yapay zekâ (2026-11-26): Profesyonel esnafın kendi WhatsApp numarasına yazan müşteriye Claude (`claude-opus-5-5`, resmî `anthropic-ai/sdk`, effort low, sunucu tarafı yedek model) yanıt verir; ödemesiz hizmette onayla randevu açar, ödemelide link verir, yapamadığını esnafa bırakır. Sınırlar: tur başına 6 araç turu, numara başına günde 40, işletme başına günde 300 yanıt. Kararlar: Managed Agents yerine kendi döngümüz (araçlar RLS altında bizim işçimizde, konuşma KVKK gereği bizim veritabanımızda); SDK kurulumunu kullanıcı onayladı.
- Faz 10 yapay zekâ ertelenen küçükler: kuyrukta uzun bekleyen mesaj için 24 saat penceresi kontrolü yok; Randevularım linki (süresiz imzalı) ve personel adları Anthropic'e gider, müşteri olmayan numaranın devir bildiriminde `customer_id` yok; modelin yazdığı devir özeti bildirime metin olarak girer; asistan işleri hatırlatma/OTP ile aynı kuyrukta.
- Faz 10 yapay zekâ açık iş (canlıda doğrulanacak): Meta'nın gelen mesaj türleri (`reaction`, `unsupported` vb.); coexistence'ta esnafın uygulamadan yazdığı mesajlar (echo) görülmüyor, yapay zekâ ve esnaf birlikte yanıt verebilir; gerçek Claude yanıt kalitesi ve maliyet (önbellek isabeti `usage.cache_read_input_tokens`).
- Faz 10 etiketten sonra (2026-11-26): güvenlik incelemesi — asistan işi kilit beklerken boşuna "başarısız" sayılıp esnafa devrediliyordu; `tries 10` + `maxExceptions 1`, `failed()` devredilmiş konuşmaya ve asistanı olmayan pakete mesaj göndermez. `faz-10-tamam` etiketi bu commit'ten bir önceki commit'te.
- Faz 11 (2026-11-26): ertelenen küçük işler kapandı: `league/csv` güvenlik güncellemesi; erteleme kendi saatiyle çakışan saati kabul eder (aynı saate "erteleme" reddedilir); asistan aynı WABA'daki başka numaraya yanıt vermez; Paraşüt ağ hatası 500 vermez ve tekrar denenir, boş id hata sayılır (tekrar denenmez); iade edilmiş siparişte "Kesilemedi" yerine "Kesilmedi"; kendi alan adında KVKK linki doğru adres; superadmin tarihleri İstanbul saatiyle; mesajı kalmayan yapay zekâ konuşmaları budanır. Zil bildirimlerinin işletmeye göre süzülmesi zaten yapılmıştı.
- Faz 11 kararları: Google etkinliğinin personel değişince taşınması yapılmadı — kodda randevunun personelini değiştiren yol yok; personel taşıma özelliği eklenirse onunla birlikte yapılır. Superadmin saat dilimi sütun başına verildi (global ayar değil).
- Faz 11 ertelenen küçükler: tamamen iade edilmiş siparişte fatura `pending`/`issuing` iken kısa süre "Kesilmedi" görünür (eşleme yalnızca `failed`'e uygulanmalı); randevu penceresindeki KVKK linki testi sayfanın `:kvkk-url` geçirdiğini doğrulamıyor.
- Güvenlik incelemesi ve v1.1.0 (2026-12-23): ödeme penceresinde sağlayıcı formu ve adım `#[Locked]`; randevu penceresi bozuk tarih/saat/şube değerini temizler (500 yerine doğrulama); teklif, ekip ve sayfa ayarları yalnızca işletme sahibine açık (personel değiştirebiliyordu). Bağımlılıklar güncellendi (`composer audit` 92 açıktan 1'e indi). README yenilendi (banner `.github/readme/`).
- Güvenlik incelemesi açık not: `openspout` 4.x'te okuyucu DoS açığı (PKSA-fzw3-cjhk-3239) yamasız; Filament ^4 bağlıyor, uygulama yalnızca yazıcıyı kullanıyor (erişilemez). Filament openspout 5'e geçince güncelle.
- Güvenlik incelemesi kalanları kapandı (2026-12-23): yalnızca doğrulanmış alan adı benzersiz (doğrulanmamış talep sahibini engellemez); doğrulanmış alan adı her gün 05.00'te yeniden denetlenir, kayıt 3 gün üst üste görünmezse yayından kalkar; ödeme linkinde ziyaretçi başına saatlik deneme sınırı (işletmenin randevu deneme sınırı); personel yalnızca kendine randevu açar; `.env.example`'da iyzico webhook imzası açık ve `bukla:preflight` bunu denetler; CI eylemleri Node 24'lü sürümlerde (checkout@v7, setup-node@v7).
- Esnaf adresi (kullanıcı kararı 2026-12-23): `{slug}.{BUKLA_APP_DOMAIN}`. Eski `/{slug}/…` adresleri 301 ile alt alan adına gider (sorgu korunur; eski imzalı linklerin imzası geçmez, canlıda veri yok). Yerelde `BUKLA_APP_DOMAIN=localhost` (`kadirberber.localhost:8000`); testlerde `bukla.app` (phpunit.xml). Testlerde sayfa adresi `tenantUrl()` ile kurulur.
- Tanıtım sitesi (2026-12-23): `site/` (Cloudflare Workers + D1 `getbukla` + Turnstile), `getbukla.com`. Adres ayırma doğrulamasız (kullanıcı kararı); ziyaretçi (IPv4 ya da IPv6 /64) başına günde 3 ayırma, sayaç atomik ve IP yalnızca günlük tuzlu özet olarak 1 gün tutulur. Yasaklı adlar `SlugGenerator::RESERVED` ile `site/src/slug-rules.json`'da aynı (Pest testi). Kayıt silme komutu `site/README.md`'de. Açılışta devir: Faz 12 Task 10b.
- Tanıtım sitesi ertelenen küçükler (son inceleme): ad alanı silinince eski kontrol sonucu görünebilir; Turnstile isteğinde zaman aşımı yok; onay metni sürümü iki yerde elle (`site/src/api.ts`, `aydinlatma.html`); `theme-color` sabit renk; kullanılmayan `yil` değeri ve `ASSETS` bağlaması; `::ffff:` IPv6 ortak sayaca düşer; `GET /api/adres` sınırsız (WAF kuralı); gizli değer eksikse sessizce `robot`; CI site testlerini çalıştırmıyor. Cloudflare API anahtarı çok geniş yetkili (kullanıcıya daraltması önerildi).
