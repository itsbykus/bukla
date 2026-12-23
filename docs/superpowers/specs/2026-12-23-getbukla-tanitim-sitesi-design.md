# getbukla.com: tanıtım, "yakında" ve adres ayırma sitesi — tasarım

Tarih: 2026-12-23. Durum: kullanıcı onayı bekliyor (kararlar işlendi).

## Amaç ve neden

Bukla henüz canlıda değil; uygulama sunucuları şirket kurulunca açılacak (Faz 12). O güne kadar esnafın Bukla'yı tanıması ve kendi adresini (`esnafadi.bukla.app`) şimdiden ayırması isteniyor. Ayıran kişi bekleme listesine girer; canlıya çıkışta o adres yalnızca ona verilir.

Site aynı zamanda Bukla'nın kalıcı tanıtım sitesidir. Tasarımda tanıtım sitesinin yeri zaten `getbukla.com` (spec §1, §19); uygulama `bukla.app`'te kalır. Bu yüzden site doğrudan `getbukla.com`'a kurulur, canlıya çıkışta taşınmaz.

## Hedefler

- Ana sayfa: Bukla'nın ne olduğu, "yakında" mesajı ve adres ayırma formu tek sayfada.
- Adres ayırma: istenen ad uygulamanın kurallarıyla denetlenir, boşta mı anında gösterilir, form gönderilince hemen ayrılır.
- Belgeler: canlıya çıkınca Bukla'yı kullanacak **esnaf** için kısa kullanım rehberleri.
- Destek: iletişim adresi ve kısa SSS.
- GitHub deposuna link (geliştiriciler için).
- Aydınlatma metni (KVKK) ve kaydı silme yolu.
- Kayıtlar canlıya çıkışta uygulamanın veritabanına aktarılabilir olmalı.

## Hedef olmayanlar

- İngilizce sürüm (sonra eklenebilecek şekilde kurulur; şimdi yok).
- Geliştirici belgeleri (kurulum, mimari): GitHub README'de kalır.
- Ödeme, fiyat sayfası, esnaf girişi, panel önizlemesi.
- Siteden e-posta gönderimi (doğrulama, onay, bülten). Açılış e-postası Faz 12'de uygulamadan gider.
- Analitik, çerez. Çerez yok, dolayısıyla çerez bandı da yok.

## Asla olmaması gerekenler

- Uygulamada geçersiz olacak bir adresi ayırmak (yasaklı ad, yanlış biçim, uzunluk).
- Aynı adresi iki kişiye "ayrıldı" demek.
- Gereğinden fazla kişisel veri: telefon, ad soyad, IP adresi saklanmaz.
- Marka kitabının dışına çıkan görünüm ya da dil (emoji, "işleminiz başarıyla…" dili).
- Gizli anahtarın depoya girmesi (depo herkese açık).

## Kısıtlar

- Alan adları Cloudflare Registrar'da (`bukla.app`, `getbukla.com`); DNS Cloudflare'de kalmak zorunda.
- Uygulama sunucusu yok; site uygulamadan bağımsız çalışır.
- Depo herkese açık (MIT). Site kodu depoda olabilir; veriler ve anahtarlar olamaz.
- Marka: `docs/brand/MARKA-KITABI.md`, `tokens.css`, yazı tipleri kendi sunucumuzdan (Google Fonts yok), "sen" dili, emoji yok.
- Adres kuralları uygulamadakiyle birebir: `App\Tenancy\SlugGenerator::PATTERN` (`^[a-z0-9]+(?:-[a-z0-9]+)*$`), uzunluk 3–40, `SlugGenerator::RESERVED` listesi.
- KVKK: veri yurt dışında (Cloudflare, ABD) tutulur. Şirket kurulana kadar veri sorumlusu kullanıcının kendisi (gerçek kişi). Metin avukat onayına kadar taslaktır.

## Yaklaşımlar

| | Ne | Artısı | Eksisi |
|---|---|---|---|
| **A (seçildi)** | Cloudflare Workers (statik dosyalar + küçük API) + D1 + Turnstile | DNS zaten orada; tek sağlayıcı; D1 benzersizliği veritabanında sağlar; ücretsiz katman yeter | "Cloudflare kullanılmaz" kuralı değişir |
| B | Netlify/Vercel + harici veritabanı (Neon) | Cloudflare kuralı korunur | İki sağlayıcı; Netlify Forms benzersizlik sağlayamaz |
| C | GitHub Pages + Google Form | En basit | Aynı ad iki kişiye gider; "adresini ayır" vaadi bozulur |

Kullanıcı A'yı seçti (2026-12-23). Kural güncellenir: "Cloudflare yalnızca DNS, alan adları ve tanıtım sitesi (`getbukla.com`) için; uygulama Hetzner'de." (CLAUDE.md ve `docs/deploy/KURULUM.md`.)

## Kullanıcının verdiği kararlar

- Bekleme listesi adres ayırmalı: `esnafadi.bukla.app`.
- Ana sayfa hem tanıtım hem "yakında".
- Ek sayfalar: Belgeler, Destek, GitHub linki.
- Basit bir site.
- Barındırma: Cloudflare (A).
- Doğrulama: **yok, süreli ayırma** (2026-12-23; önce çift onay konuşuldu, kullanıcı vazgeçti). Kabul edilen risk: biri açılışa kadar adları sahte e-postalarla tutabilir; açılış e-postasından sonra 14 gün içinde kayıt olunmayan ad serbest kalır.
- Form avukat onayını beklemeden açılır (taslak aydınlatma metniyle).
- Sitede söz verilenler: ayrılan adres açılış e-postasından sonra **14 gün** tutulur; fiyat yazılmaz, "Fiyatlar açılışta duyurulacak"; açılış "2027'de".
- Cloudflare kurulumunu Claude yapar (`CLOUDFLARE_*` anahtarlarıyla; yetki yetmeyen adım kullanıcıya panel adımı olarak verilir).
- Site `getbukla.com`'da (alan adı 2026-12-23'te Cloudflare'den alındı).
- Belgeler esnaf için.
- Onaylanan öneriler: form yalnızca e-posta + adres + onay alır; destek `destek@getbukla.com` (Cloudflare e-posta yönlendirmesiyle kullanıcının gelen kutusuna); şimdilik yalnızca Türkçe.

## Tasarım

### Sayfalar

| Adres | İçerik |
|---|---|
| `/` | Başlık ("Linkini paylaş, gerisi Bukla'da."), "Yakında" rozeti, adres ayırma formu, "Neler var" (README'deki özellik grupları, esnaf diliyle), "Nasıl çalışır" (3 adım), açık kaynak notu ve GitHub linki, alt bilgi |
| `/belgeler/` | Rehber listesi; başta "Bukla açılınca böyle çalışacak" notu |
| `/belgeler/<rehber>/` | 6 rehber: sayfanı aç; hizmet ve fiyat ekle; randevular; ödeme al (IBAN, kapora); WhatsApp'ı bağla; kendi alan adını bağla. İçerik spec ve uygulamadaki gerçek akıştan yazılır; ekran görüntüsü yok (sonra) |
| `/destek/` | `destek@getbukla.com`, kısa SSS (ne zaman açılıyor: "2027'de"; ücret: "Fiyatlar açılışta duyurulacak"; adresim ne kadar ayrılı kalır: açılış e-postasından sonra 14 gün; kaydımı nasıl silerim: `destek@bykus.tr`), geliştiriciler için GitHub Issues linki |
| `/aydinlatma/` | Bekleme listesi aydınlatma metni (taslak) |
| 404 | Marka uyumlu "Sayfa bulunamadı" |

Üst menü: logo (ana sayfa), Belgeler, Destek, GitHub. Alt bilgi: Aydınlatma metni, Destek, GitHub, "Bukla açık kaynaktır (MIT)".

### Adres ayırma akışı

1. Ziyaretçi adı yazar. Sayfa yazarken (gecikmeli) `GET /api/adres/<ad>` ile sorar: `uygun` | `gecersiz` (neden: biçim, uzunluk, yasaklı) | `alinmis`.
2. E-posta, onay kutusu ve Turnstile ile `POST /api/bekleme` gönderilir. Sunucu her şeyi yeniden denetler (Turnstile, biçim, yasaklı liste, alınmış mı, onay).
3. Uygunsa kayıt açılır ve ad hemen ayrılır. Ekranda "Adresin ayrıldı: `esnafadi.bukla.app`" ve canlıya çıkışta ne olacağı (açılış e-postası, 14 gün) yazar. E-posta gönderilmez.
4. İki istek aynı ada aynı anda gelirse veritabanının benzersiz dizini birini reddeder; o kişiye "Bu adres az önce alındı, başka bir ad seç" denir.

Kurallar:
- Benzersizlik veritabanında: `slug` üzerinde benzersiz dizin.
- Bir e-posta birden çok ad ayırabilir (bir kişinin birden çok işletmesi olabilir; ayrıca doğrulama olmadığından e-posta başına tek ad kuralı, başkasının e-postasını yazarak o kişiyi engellemeye açık olurdu).
- Kötüye kullanım: Turnstile her gönderimde; ziyaretçi başına günde en fazla 3 ayırma. Sayaç IP adresini saklamadan tutulur (Workers rate limiting bağlaması ya da günlük tuzla karıştırılmış IP özeti; uygulayıcı seçer, düz IP saklanmaz).
- Ad ve e-posta küçük harfe çevrilir, boşluklar kırpılır; e-posta biçimi denetlenir.

### Veri (D1)

`reservations`: `id`, `slug`, `email`, `consent_version`, `consented_at`, `created_at`.
Dizinler: `slug` benzersiz; `email` (silme taleplerinde arama için).

IP, tarayıcı bilgisi ya da ad soyad saklanmaz.

### Yasaklı adlar tek kaynakta

Sitedeki yasaklı ad listesi uygulamadaki `SlugGenerator::RESERVED`'in kopyasıdır (`site/` içinde JSON). Uygulamaya bir Pest testi eklenir: iki liste ve uzunluk sınırları aynı değilse CI kırılır.

Ayırma açılmadan önce uygulamanın listesine eklenir (Claude'un kararı; onaylanan ad bir söz olduğu için liste önceden tamamlanmalı): `sites` (özel alan adı hedefi `sites.bukla.app`), `domains`, `bukla`, `getbukla`.

### E-posta

- Site e-posta göndermez (doğrulama yok). Açılış e-postası Faz 12'de uygulamanın e-posta ayarıyla gider.
- `destek@getbukla.com`: Cloudflare Email Routing ile kullanıcının kendi gelen kutusuna yönlenir (yalnızca alma, ücretsiz).

### Yönlendirmeler ve alan adları

- `getbukla.com`: Worker'ın özel alan adı. `www.getbukla.com` → `getbukla.com` (301).
- `bukla.app` ve `www.bukla.app` → `https://getbukla.com` (302, Cloudflare Redirect Rule). 302: canlıya çıkışta kural silinir, tarayıcılar kalıcı olarak hatırlamaz.
- `*.bukla.app` şimdilik boş kalır.

### KVKK

- Veri sorumlusu (kullanıcı verdi, 2026-12-23): Mithat Kuş; telefon 0537 568 86 89; e-posta `destek@bykus.tr`. KVKK başvuruları bu e-postaya yapılır. Bu bilgiler sitede ve herkese açık depoda görünür (kullanıcının kararı).
- Aydınlatma metni: veri sorumlusu (yukarıdaki bilgiler), amaç (adres ayırma ve açılış bildirimi), veriler (e-posta, ad, onay zamanı), hukuki sebep, yurt dışı aktarım (Cloudflare, ABD), saklama süresi, haklar ve başvuru yolu (`destek@bykus.tr`). Genel destek `destek@getbukla.com`'da kalır.
- Onay kutusu zorunlu ve ayrı; metin sürümü (`consent_version`) kayıtla saklanır.
- Saklama: açılış e-postasından 14 gün sonra kayıt olunmayan ayırmalar silinir; kayıt olanlarınki uygulamaya geçer. Silme talebi `destek@bykus.tr`'ye; elle silinir.
- Avukat ve kullanıcı işleri listesine eklenir (PROGRESS "Kullanıcının işleri").

### Canlıya çıkışta devir (Faz 12'ye eklenir, şimdi yapılmaz)

- D1'den kayıtlar dışa aktarılır, uygulamanın Postgres'ine `slug_reservations` tablosu olarak alınır.
- Kayıt formu: ayrılmış bir adı yalnızca aynı e-postayla kayıt olan alabilir. Açılış e-postası herkese gider; 14 gün içinde kayıt olunmayan ad serbest kalır.
- `bukla.app` yönlendirme kuralı silinir.

### Kod yapısı ve araçlar

- Depoda `site/` klasörü; kendi `package.json`'u ve `wrangler.jsonc`'si var. Uygulamadan bağımsız.
- Statik sayfalar: düz HTML + CSS, çatı yok. Ortak üst ve alt bilgi küçük bir derleme betiğiyle eklenir (ya da elle tekrarlanır; uygulayıcının kararı). `tokens.css` ve yazı tipleri derlemede `docs/brand/` ve `public/fonts/`'tan kopyalanır; değerler elle yazılmaz.
- API: tek bir Worker (TypeScript), `run_worker_first` yalnızca `/api/*` için.
- Gizli değerler: Turnstile gizli anahtarı `wrangler secret` ile; depoya girmez. Yerelde `CLOUDFLARE_*` adları `.env`'ye komutla kopyalanır, `.env.example`'a adları yazılır.
- Testler: adres kuralları, API uçları (geçerli, geçersiz, yasaklı, alınmış, yarış, Turnstile reddi, sınır aşımı) için Worker testleri; yasaklı liste eşitliği için uygulamada Pest testi.
- Yayın: ilk aşamada elle `npx wrangler deploy`. CI'dan otomatik yayın sonra.

## Uygulayıcıya kalanlar

- Sayfa metinlerinin son hâli (marka kitabının ses ve tonuna göre), rehberlerin içeriği.
- Görsel düzenin ayrıntıları (marka bileşenleri: `bk-btn`, rozet; README banner'ı).
- Ortak üst/alt bilginin nasıl paylaşılacağı.
- Worker test aracı.
