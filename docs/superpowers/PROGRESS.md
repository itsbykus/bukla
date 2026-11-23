# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Aktif faz:** Faz 6: Esnaf paneli tamamı (henüz başlamadı)
- **Faz durumu:** Faz 5 tamamlandı (faz-05-tamam). Faz 6 kullanıcı onayı bekliyor.
- **Aktif plan dosyası:** yok (Faz 6 planı onaydan sonra writing-plans ile yazılacak)
- **Son tamamlanan görev:** Faz 5 Task 8 (faz kapısı + son inceleme düzeltmesi)
- **Sıradaki adım:** Kullanıcı "devam" derse Faz 6 (Esnaf paneli tamamı) ayrıntılı planını yaz. Meta test uygulaması gelince `php artisan bukla:whatsapp-platform-templates` ve `bukla:whatsapp-smoke {numara}` (Faz 5 açık iş); iyzico anahtarları gelince `bukla:iyzico-smoke` (Faz 3 açık iş).
- **Son commit:** faz-05-tamam etiketi
- **Uygulama yöntemi:** Native, ledger: .superpowers/sdd/2026-11-22-faz-05-whatsapp/progress.md

## Fazlar

| Faz | Durum | Etiket |
|---|---|---|
| 1 Temel | tamamlandı | faz-01-tamam |
| 2 Esnaf sayfası + randevu motoru | tamamlandı | faz-02-tamam |
| 3 Ödeme | tamamlandı (sandbox doğrulaması açık) | faz-03-tamam |
| 4 Müşteri akışı | tamamlandı | faz-04-tamam |
| 5 WhatsApp | tamamlandı (Meta doğrulaması açık) | faz-05-tamam |
| 6 Esnaf paneli tamamı | bekliyor | — |
| 7 Standart/Pro özellikleri | bekliyor | — |
| 8 KVKK, yasal, güvenlik | bekliyor | — |
| 9 MVP yayını (GitHub v1.0.0 + otomatik deploy) | bekliyor | — |

## Kullanıcının işleri (şirket kurulduktan sonra; geliştirme iyzico sandbox + Meta test uygulamasıyla ilerler)

- [ ] Meta Business doğrulaması + Tech Provider başvurusu
- [ ] Meta uygulaması (Faz 5 doğrulaması için): WhatsApp ürünü, Embedded Signup yapılandırması (config_id), platform numarası + system user token, webhook adresi `/webhooks/whatsapp`. Anahtarlar.env'ye: WHATSAPP_APP_ID, WHATSAPP_APP_SECRET, WHATSAPP_CONFIG_ID, WHATSAPP_WEBHOOK_VERIFY_TOKEN, WHATSAPP_PLATFORM_WABA_ID, WHATSAPP_PLATFORM_PHONE_NUMBER_ID, WHATSAPP_PLATFORM_TOKEN
- [ ] iyzico pazaryeri başvurusu ve sorular (bireysel alt üye, tekrarlı çekim, oranlar)
- [ ] iyzico sandbox hesabı + IYZICO_API_KEY / IYZICO_SECRET_KEY / IYZICO_MERCHANT_ID anahtarlar.env'ye (Faz 3 Task 11 için; pazaryeri + Abonelik eklentisi açık olmalı)
- [ ] Marka adı + alan adı
- [ ] Avukat: yasal metin şablonları (Faz 8 öncesi)

## Notlar / yarım kalanlar

- Faz 3 açık iş: iyzico sandbox doğrulaması yapılmadı (anahtar yok). Doğrulanacaklar: form sonucunda paymentTransactionId, reddedilen kartın yanıt biçimi, onaylanmış kalemin iadesi, iyziCommissionFee birimi, abonelik eklentisi + fiyat planı fiyat biçimi + abonelik yanıt biçimi, aynı üründe paket değiştirme, yeniden denemenin aynı orderReferenceCode'u kullanması, iyzico form JS'inin pencere içinde çalışması.
- Faz 3 ertelenen küçükler: ledger'daki "minor (deferred)" satırları (M1, M2, M4, M5, M7, M8, M10).
- Karar bekleyen: küçük kaporalarda Profesyonel paketin %3 kesintisi iyzico ücretinin (~%2,99 + ₺0,25) altında kalabilir.
- Faz 4 sonrası inceleme (2026-11-23): 1 (proxy) ve 2 (paket geçerliliği randevu gününe göre) düzeltildi (49a0534, etiketten sonra). Açık: 3 (tür → özellik eşlemesi üç yerde, Faz 7'de birleştir), 4 (erteleme bozuk tarihle 500).
- Faz 4 ertelenen küçükler: ledger'daki "Final: minor (deferred)" satırları (erteleme kendi saatiyle çakışan saati reddediyor, bozuk tarih 500, sonuç sayfasında paket bilgisi, formda "Hizmet adı" etiketi).
- **Yerel veritabanı sıfırlandı (2026-11-23, Faz 4 Task 3):** `migrate:fresh --env=testing` `.env.testing` olmadığı için geliştirme veritabanında çalıştı. Superadmin hesabı ve Faz 3 deneme verisi gitti. Yeniden açmak için: `php artisan bukla:make-superadmin`. Yerelde şimdi planlar ve deneme esnafı var: `kadirberber`, giriş `kadir@example.test` / `deneme-1234` (yalnızca yerel). Kural: test veritabanı için `--env=testing` kullanma; testler phpunit.xml ile `platform_test`'e gider.
- OTP sürücüsü yerelde `log` (kod `storage/logs/laravel.log`'da); canlıda `OTP_DRIVER=whatsapp`. WhatsApp sürücüsü yerelde `fake` (panelde "Deneme bağlantısı kur").
- Faz 5 açık iş: Meta doğrulaması yapılmadı (uygulama yok). Doğrulanacaklar `bukla:whatsapp-smoke` çıktısında listeli: coexistence olayında phone_number_id, güncel Graph sürümü, şablon gövdesinde URL, "şablon zaten var" hata kodu, bağlantıyı koparan hata kodları, account_update olay adları.
- Faz 5 ertelenen küçükler: ledger'daki "Final: minor (deferred)" satırları (hatırlatma penceresinde alınan randevuya hemen hatırlatma, EN şablon metinleri yok, webhook istek sınırı, superadmin sütunu satır başına sorgu).

- Faz 2 sonrası ekler (kullanıcı kararı 2026-11-22): randevu kötüye kullanım sınırları işletme ayarı oldu (59a6203); esnaf tema rengi listesi Claude tarafından belirlendi (tokens.json color.tenantThemes, 8 renk) ve Sayfam'a eklendi.
- Superadmin hesabı açılmıştı; yerel veritabanı sıfırlandığı için yeniden açılmalı (yukarıya bak). İlk girişte MFA kurulacak.
