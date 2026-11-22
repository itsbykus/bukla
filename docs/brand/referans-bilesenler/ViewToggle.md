# ViewToggle

Esnaf sayfasının imza bileşeni: profil başlığının altında duran, sayfa kaydırılırken üstte yapışık kalan Bio / Mağaza düğmesi.

- Varsayılan değer her zaman `bio`.
- `shopCount` ürün sayısını gösterir ("Mağaza · 6"); 0 ise Mağaza seçeneği gizlenir.
- Geçiş anlıktır. Tüketici her görünümün kendi adresini (`/{slug}`, `/{slug}/magaza`) adres çubuğuna yazar.
- Yapışık konumu (`position: sticky`) kapsayıcı sağlar.
