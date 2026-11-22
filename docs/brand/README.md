# Bukla marka sistemi: Claude Code için uygulama notları

Bu klasör Bukla'nın marka kimliğinin tek kaynağıdır. Arayüzle ilgili her işte önce `MARKA-KITABI.md` dosyasını oku.

## Dosyalar

| Dosya | Ne işe yarar |
|---|---|
| `MARKA-KITABI.md` | Ses ve ton, renk, tipografi, şekil, logo, ikon, hareket kuralları. Arayüz metinleri buna göre yazılır. |
| `tokens.json` | Tüm token'ların kaynağı (renk, tipografi, boşluk, köşe, gölge). Değer değişecekse burada değişir. |
| `tokens.css` | `tokens.json`'dan üretilmiş CSS değişkenleri. Açık tema `:root`, koyu tema `[data-theme="dark"]`. |
| `logos/` | İşaret (yeşil ve krem) ve uygulama ikonu SVG'leri. |
| `referans-bilesenler/` | Bileşen kuralları (`*.md`), stil referansı (`bundle.css`) ve React referansı. |

## Kurallar

1. **Renk, boşluk ve köşe değerlerini kodda sabit yazma.** Her zaman `tokens.css` değişkenlerini kullan: `var(--bukla)`, `var(--space-4)`, `var(--radius-pill)`. Tailwind kullanılıyorsa tema ayarları bu değişkenlere bağlanır; hex değeri Tailwind config'ine kopyalanmaz.
2. **React referansını kopyalama.** `react-referans.js` yalnızca görünüm ve davranış referansıdır. Proje Laravel + Blade/Livewire + Alpine kullanıyor. Bileşenleri Blade bileşeni olarak yeniden kur:
   - `<x-bukla.button>`, `<x-bukla.badge>`, `<x-bukla.view-toggle>`
   - `<x-bukla.link-button>`, `<x-bukla.offer-card>`, `<x-bukla.time-slots>`, `<x-bukla.logo>`

   Sınıf adları ve CSS kuralları için `referans-bilesenler/bundle.css`'i temel al.
3. **Yazı tiplerini kendi sunucumuzdan sun.** Bricolage Grotesque ve Plus Jakarta Sans'ın woff2 dosyalarını indir, `public/fonts/` altına koy, `@font-face` ile yükle. Google Fonts'a doğrudan bağlanma: hem dış bağımlılığı azaltır hem de ziyaretçi IP'sinin yurt dışına aktarılmasını önler (KVKK). Referans `bundle.css`'teki `@import` satırını üretim koduna taşıma.
4. **Filament panelleri:** Birincil rengi `#0e5a4b` (`bukla`) olarak ayarla; Filament'in istediği ton skalasını bu renkten üret. Panel yazı tipi Plus Jakarta Sans olsun. Koyu temada `bukla` rengi `#4fc2a5` ve üzerindeki metin koyu (`on-bukla`).
5. **Esnaf tema rengi:** Esnafın seçtiği renk yalnızca `--bukla` (ve gerekiyorsa `--bukla-soft`, `--on-bukla`) değişkenini, sayfa kapsayıcısı üzerinde ezer. Seçenekler `tokens.json` → `color.tenantThemes` listesinden gelir (kontrast şartları MARKA-KITABI.md'de, denetim `tests/Feature/TenantThemeTest.php`'de). `tokens.css` `--focus-ring`'i `:root`'ta `--bukla`'dan türettiği için kapsayıcıda yeniden tanımlanır.
6. **Metinler:** Arayüz metinleri çeviri dosyalarında, "sen" diliyle, `MARKA-KITABI.md` > "Ses ve ton" bölümüne göre yazılır. Düğmeler fiille başlar: "Randevu al", "Satın al", "Abone ol".
7. **Erişilebilirlik:** Odak halkası her etkileşimli öğede (`2px surface + 2px focus-ring`). Dokunma hedefleri en az 44px. Dolu saat üstü çizili ve "dolu" olarak okunur. `prefers-reduced-motion` desteklenir.
8. **Değişiklik:** Marka değerlerinde değişiklik gerekiyorsa önce `tokens.json` güncellenir, `tokens.css` ondan yeniden üretilir.
