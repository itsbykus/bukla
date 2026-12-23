# getbukla.com

Bukla'nın tanıtım sitesi: "yakında" sayfası, `esnafadi.bukla.app` adres ayırma (bekleme listesi), Belgeler, Destek ve Aydınlatma metni. Uygulamadan bağımsızdır; Cloudflare Workers (statik dosyalar + `/api/*`), D1 ve Turnstile üzerinde çalışır.

Tasarım: [`docs/superpowers/specs/2026-12-23-getbukla-tanitim-sitesi-design.md`](../docs/superpowers/specs/2026-12-23-getbukla-tanitim-sitesi-design.md)

## Yapı

- `pages/`: sayfalar. Her sayfa `<!-- baslik: … -->` ve `<!-- aciklama: … -->` ile başlar ve `pages/_layout.html` içine yerleştirilir.
- `static/`: `site.css`, `form.js`. Renk, boşluk ve yazı tipleri `docs/brand/` ve `public/fonts/`'tan derlemede kopyalanır; elle yazılmaz.
- `src/`: Worker. `GET /api/adres/:ad` (boşta mı), `POST /api/bekleme` (ayır).
- `src/slug-rules.json`: adres kuralları ve yasaklı adlar; uygulamadaki `App\Tenancy\SlugGenerator` ile aynı olmak zorunda (`tests/Feature/SiteSlugRulesTest.php` denetler).
- `migrations/`: D1 şeması.
- `mockup/cihazlar.html`: ana sayfadaki cihaz görselinin (`static/cihazlar.png`, 1600×1000, şeffaf) kaynağı. Yeniden üretmek için: `npm run build`, dosyayı `dist/_cihazlar.html` olarak kopyala, `dist/`'i yerelde sun, 1600px genişlikte açıp `#sahne` öğesinin şeffaf zeminli ekran görüntüsünü al. Örnek işletmeler uydurmadır.

## Yerelde

```bash
npm ci
cp .dev.vars.example .dev.vars        # Turnstile test anahtarları
npx wrangler d1 migrations apply getbukla --local
npm run dev                           # http://127.0.0.1:8787
npm test
```

## Yayın

Gerekenler `.env` içinde (git dışı): `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID`. Gizli değerler Worker'a `npx wrangler secret put TURNSTILE_SECRET` ve `RATE_SALT` ile verilir.

```bash
npx wrangler d1 migrations apply getbukla --remote
npm run deploy
```

## Kayıt silme (KVKK)

`destek@bykus.tr`'ye gelen talepte:

```bash
npx wrangler d1 execute getbukla --remote --command "DELETE FROM reservations WHERE email = 'kisi@ornek.com'"
```
