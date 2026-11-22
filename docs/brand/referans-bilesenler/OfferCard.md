# OfferCard

Mağaza görünümündeki iki sütunlu ızgaranın kartı. Dört teklif türünü taşır; düğme metni türden gelir.

- Tüketici sağlar: `title`, `price`, isteğe bağlı `meta` ("45 dk · Yüz yüze"), `oldPrice`, `badge`, `image`.
- Görsel yoksa kart, türün adını `bukla-soft` zeminde gösterir; boş gri kutu olmaz.
- İndirim rozeti `safran`. Fiyat `price` stiliyle, eski fiyat üstü çizili `ink-muted`.
- Kart tek tıkla ödemeye götürür, sepet yoktur.
