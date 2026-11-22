Bukla, hizmet satan herkesin tek linki. Kuaför, berber, diyetisyen, psikolog, koç ve freelancer tek bir linkle tanıtım yapar, randevu verir, ödeme alır ve dijital ürün satar. Bu sistem Bukla'nın herkese açık esnaf sayfasında, esnaf panelinde, tanıtım sitesinde ve reklamlarda kullanılacak her şeyin kaynağıdır.

## Marka özü

- **Vaat:** "Linkini paylaş, gerisi Bukla'da." Esnaf telefon trafiğiyle, IBAN takibiyle, WhatsApp'tan saat ayarlamakla uğraşmaz.
- **Konum:** Salon programı değil, mağaza programı değil: ikisinin arasında, sabit menüsü olmayan esnafın dijital tezgâhı.
- **Kişilik:** Mahallenin işini bilen, güler yüzlü çırağı. Pratik, sıcak, güvenilir; esprili ama hiçbir zaman şımarık değil.
- **İsmin hikâyesi:** "Book" + Türkçe "-la" eki: *Bukla'la*, yani randevunu ayarla. İkinci katman: saçtaki **bukle**. Logo bu kıvrımdan doğar, şekil dili de bu yüzden yuvarlaktır.

## İsim yazımı

- Metinde her zaman **Bukla** (baş harf büyük). Logoda küçük harf: **bukla**.
- Ekler kesme işaretiyle: Bukla'da, Bukla'yla, Bukla'ya, Bukla'nın.
- Fiil olarak kullanılabilir, ama yalnızca reklam ve sosyal medyada: "Bukla'la, kapora gelsin."
- Asla: BUKLA, Bookla, Bukla App, bukla.app (adres yalnızca link olarak geçer).

## Ses ve ton

Bukla esnafla **sen** diliyle konuşur; esnafın müşterisine de aynı şekilde. Kısa cümleler, somut sayılar, sıfır jargon. Teknik terim yerine esnafın kelimesi: "alt üye" değil "ödeme alma bilgilerin", "webhook" değil hiçbir şey.

| Yap | Yapma |
|---|---|
| Randevu al | Randevu oluşturmak için tıklayınız |
| Kaporan alındı, saatin kesinleşti. | İşleminiz başarıyla gerçekleştirilmiştir! |
| Bu saat dolu. Yakın saatler: 14.30, 15.00 | Seçilen zaman dilimi müsait değildir. |
| 5 dakikada sayfan yayında. | Dijital dönüşümünüzü hızlandırın 🚀 |
| Ödeme bilgilerini sonra da ekleyebilirsin. | Zorunlu alan! |

- Düğmeler fiille başlar, cümle düzeninde yazılır: "Randevu al", "Satın al", "Abone ol", "Linki kopyala".
- Ünlem en fazla bir tane, yalnızca gerçekten sevinilecek anda ("İlk randevun geldi!").
- Emoji arayüzde yok. WhatsApp mesajlarında en fazla bir tane, satır başında değil.
- Para: "₺450" (sembol başta, boşluksuz; kuruşsuz tutarda ",00" yok: "₺1.234,56" ama "₺450"). Saat: "14.30". Tarih: "24 Kasım Pazartesi". *(Sembolün yeri 2026-11-22 kullanıcı kararıyla başa alındı.)*
- Mesleğe göre kelime değişir: kuaför ve berberde **Müşteri / Usta**, danışmanlık mesleklerinde **Danışan / Uzman**. Bunu çeviri katmanı yapar; metinler sabit yazılmaz.

**Örnek WhatsApp onay mesajı:**

> Merhaba Elif, 24 Kasım Pazartesi 14.30'daki saç kesimi randevun Ayşe Kuaför'de kesinleşti. Kapora: ₺150. Randevunu görmek ya da değiştirmek için: bukla.app/r/…

## Renk

- Zemin `surface`, metin `ink`. Kartlar ve alt pencere `surface-raised`.
- **`bukla`** markanın rengidir: birincil düğme, seçili saat, aktif sekme, linkler. Bir ekranda tek bir birincil düğme olur.
- `bukla` dolgusunun üzerine her zaman `on-bukla` yazılır; koyu temada bu koyu renktir, beyaz sabit yazma.
- **`safran`** yalnızca dolgudur: indirim ve "Yeni" rozeti, kampanya şeridi, reklam vurgusu. Üzerine `on-safran`. Açık zeminde safran metin kullanma.
- `bukla-soft` ve `lokum` yumuşak zeminlerdir: seçim vurgusu, yorumlar, bilgi kutuları. Üzerlerine `ink` yazılır.
- `danger` ve `info` yalnızca durum içindir ve her zaman bir kelime ya da ikonla gelir ("İptal edildi", "Gelmedi"). Başarı durumu ayrı bir yeşille değil, `bukla` ve onay ikonuyla gösterilir.
- Etkileşimli kontrollerin kenarı `line-strong`, süs ayraçları `line`.
- Gradyan, neon, mor-mavi geçiş kullanılmaz. Bukla düz renklerle konuşur.

**Esnaf tema rengi:** Esnaf panelden kendi sayfası için tema rengi seçebilir. Bu renk yalnızca `bukla` token'ının yerine geçer; seçenekler 3:1 kontrast sınırını geçen hazır bir listeden gelir, serbest renk seçici yoktur.

Liste `tokens.json` içinde `color.tenantThemes` altındadır: Çini (Bukla, varsayılan), Deniz, Nar, Erik, Kiremit, Zeytin, Kahve, Antrasit. Her seçenek açık ve koyu tema için `bukla`, `bukla-soft` ve `on-bukla` değerlerini taşır. `bukla` bağlantı metni olarak da kullanıldığından şart 3:1'den sıkıdır: iki temada da `bukla` zemin üzerinde 4.5:1, `on-bukla` `bukla` üzerinde 4.5:1, `ink` `bukla-soft` üzerinde 4.5:1, `bukla` `bukla-soft` üzerinde 3:1. Bunu `tests/Feature/TenantThemeTest.php` denetler; yeni renk eklenirse test geçmeden listeye girmez. *(Liste 2026-11-22'de belirlendi.)*

## Tipografi

- Başlıklar **Bricolage Grotesque** (`display`, `display-xl`, `title`): biraz kıvrak, karakterli, Türkçe karakterlerin tamamını taşır.
- Metin **Plus Jakarta Sans** (`heading`, `body-lg`, `body`, `small`, `label`, `price`).
- İşletme adı esnaf sayfasında `title`. Ürün fiyatı `price`, eski fiyat `small` + `ink-muted` + üstü çizili.
- Büyük harfle yazılmış başlık yok; vurgu ağırlıkla yapılır.
- Satır uzunluğu metinde 60–70 karakteri geçmez.

## Şekil dili

- İmza şekil **hap (pill)**: düğmeler, rozetler, Bio/Mağaza düğmesi, bio linkleri `radius-pill`.
- Kartlar ve alt pencere `radius-lg`, kart görselleri `radius-md`, saat kutuları ve giriş alanları `radius-sm`.
- Keskin köşe yok. Desen gerektiğinde çeyrek daire yayları kullanılır (buklenin kıvrımı).
- Gölge hafiftir (`shadow-card`); ayrımı esas olarak zemin rengi yapar. Alttan açılan pencere ve yapışkan düğme `shadow-sheet` taşır.

## Boşluk ve yerleşim

- 4px tabanlı ölçek: `space-1` … `space-7`.
- Esnaf sayfası telefon önceliklidir: en fazla 480px genişlik, kenar boşluğu `space-4`, bölümler arası `space-5`.
- Mağaza ızgarası iki sütundur, aralık `space-3`.
- Dokunma hedefleri en az 44px (düğme `md` boyu, saat kutuları).

## Logo

- **İşaret:** Küçük harf "b". Gövdesinin tepesi bir bukle gibi kıvrılır, karnı tam bir daire. Hem buklenin kıvrımını hem bir linkin halkasını anlatır.
- **Kilit:** İşaret + `display` ağırlığında küçük harf "bukla". Uygulamada `Logo` bileşeniyle kullanılır.
- Açık zeminde `bukla`, koyu ve renkli zeminde `surface` (krem) mürekkep. Başka renk, gölge, kontur, eğme yok.
- Çevresinde en az işaret yüksekliğinin yarısı kadar boş alan bırak. 16px'in altında yalnızca işaret kullanılır.
- Uygulama ikonu ve favicon: `bukla` zeminli, `radius-lg` köşeli karede krem işaret (`assets/Logos/bukla-app-icon.svg`).
- Ücretsiz paketteki sayfa altı imzası: "bukla ile oluşturuldu", `small` + `ink-muted`, işaret 14px.

## İkonlar

- Çizgi ikon seti, 24px ızgara, 1.75 çizgi kalınlığı, yuvarlak uç ve köşe. Lucide bu tarife uyar ve önerilen settir.
- İkon her zaman metnin rengini alır (`ink`, `ink-muted` ya da `on-bukla`); renkli ikon yok.
- Yalnız ikonlu düğme yalnızca evrensel eylemler için (kapat, geri, paylaş) ve her zaman erişilebilir bir etiketle.

## Görseller

- Esnafın kendi fotoğrafları kahramandır: kesim, salon, danışmanlık odası, ürün kapağı. Bukla bunların etrafında sessiz kalır.
- Pazarlama görsellerinde gerçek esnaf ve gerçek mekân; stok "gülen ofis çalışanı" fotoğrafı kullanılmaz.
- İllüstrasyon gerekiyorsa düz renkli, token renkleriyle, yay ve hap şekillerinden kurulur.

## Hareket

- Kısa ve işlevsel: alt pencere 240ms, sekme geçişi 160ms, `ease-out`.
- Bio/Mağaza geçişi anlıktır, sayfa yeniden yüklenmez.
- Kutlama animasyonu yok; ilk randevu bile sade bir mesajla karşılanır.
- `prefers-reduced-motion` açıkken tüm geçişler kapanır.

## Durumlar ve erişilebilirlik

- Odak halkası `focus-ring`: 2px `surface` boşluğu, ardından 2px `bukla`. Her etkileşimli öğede görünür.
- Metin kontrastı her iki temada en az 4.5:1; kontrol kenarları ve ikonlar 3:1.
- Dolu saat yalnızca soluklaştırılmaz, üstü çizilir ve "dolu" olarak okunur.
- Devre dışı düğme yerine, neden yapılamadığını söyleyen bir satır tercih edilir.

## Slogan ve kampanya dili

- Ana slogan: **Linkini paylaş, gerisi Bukla'da.**
- Kısa: **Tek link. Randevu, ödeme, mağaza.**
- Esnafa: "5 dakikada sayfan yayında." / "Kaporasız randevu, gelmeyen müşteri demek." / "IBAN atma, link at."
- Meslek reklamları için kalıp: "[Meslek] için tek link: [en büyük dert] bitti." Örnek: "Kuaförler için tek link: 'Yarın 3'e yer var mı?' mesajları bitti."
