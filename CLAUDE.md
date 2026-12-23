# Proje: Bukla (randevu + mağaza platformu)

## Önce oku
- Tasarım: `docs/superpowers/specs/2026-11-22-randevu-magaza-platformu-design.md`
- Yol haritası ve çalışma kuralları: `docs/superpowers/plans/2026-11-22-00-yol-haritasi.md`
- Durum: `docs/superpowers/PROGRESS.md`

## Marka
- Arayüz, metin ve tasarımla ilgili her işte önce `docs/brand/README.md` ve `docs/brand/MARKA-KITABI.md` dosyalarını oku. Renk, boşluk, köşe ve gölge değerlerini kodda sabit yazma; `docs/brand/tokens.css` değişkenlerini kullan. Ürün adı "Bukla"dır.

## Kurallar (kullanıcı kararı)
- **Faz kapısı:** Her faz sonunda DUR, özet ver, onay iste. Kullanıcı "devam" demeden sonraki faza geçme. Yeni fazın ayrıntılı planı faz başında writing-plans ile yazılır.
- **"Kaldığın yerden devam et":** PROGRESS.md → aktif plan dosyası → `git status` + `git log -3` → yarım değişiklik varsa incele ve testleri çalıştır → ilk `[ ]` adımdan devam et.
- Biten her adımın kutusunu `[x]` yap. Biten her görevden sonra yerel commit at ve PROGRESS.md'yi güncelle.
- **GitHub:** Depo `https://github.com/itsbykus/bukla` (herkese açık, MIT; son sürüm `v1.3.2`). Biten her görevin commit'i `main`'e push edilir → GitHub Actions (testler, imaj, yedek denemesi) → depoda `COOLIFY_WEBHOOK_URL` tanımlıysa Coolify deploy. Kurulum: `docs/deploy/KURULUM.md`.
- n8n ve Supabase kullanılmaz. Cloudflare yalnızca DNS, alan adları (Cloudflare Registrar) ve tanıtım sitesi `getbukla.com` (Workers + D1, `site/`) için; uygulama Hetzner'de (kullanıcı kararı 2026-12-23).
- Gizli değerler: `~/.secrets/anahtarlar.env` okunmaz. Gerekenler komutla `.env`'ye kopyalanır. `.env` git dışında kalır, adlar `.env.example`'da tutulur.
- Kullanıcıyla Türkçe konuş.

## Yerel geliştirme ortamı
- PostgreSQL 17 kümesi: `~/.pgdata/17` (Windows servisi değil). Bilgisayar yeniden başlarsa önce başlat:
  `"/c/Program Files/PostgreSQL/17/bin/pg_ctl.exe" -D "$HOME/.pgdata/17" -l "$HOME/.pgdata/17.log" -o "-p 5432 -c listen_addresses=localhost" start` (arka planda çalıştır)
  Kontrol: `"/c/Program Files/PostgreSQL/17/bin/pg_isready.exe" -h localhost`
- Windows PHP OpenSSL ayar dosyasını bulamaz; VAPID/Web Push (EC anahtarları) için testlerden ve `bukla:vapid`'den önce:
  `export OPENSSL_CONF="$(dirname "$(php -r 'echo PHP_BINARY;')")/extras/ssl/openssl.cnf"` (Linux sunucuda gerekmez)
- Parolalar: `.local/pg-superuser.txt`, `.local/pg-app.txt` (git dışı, içerik yazdırılmaz). Uygulama rolü `platform` (superuser değil).
- Görev kayıt defteri (ledger): `.superpowers/sdd/<plan-adı>/progress.md`
