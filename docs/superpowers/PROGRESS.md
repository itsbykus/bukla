# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Aktif faz:** Faz 4: Müşteri akışı (henüz başlamadı)
- **Faz durumu:** Faz 3 tamamlandı (faz-03-tamam). Faz 4 kullanıcı onayı bekliyor.
- **Aktif plan dosyası:** yok (Faz 4 planı onaydan sonra writing-plans ile yazılacak)
- **Son tamamlanan görev:** Faz 3 Task 11 (faz kapısı + inceleme düzeltmeleri)
- **Sıradaki adım:** Kullanıcı "devam" derse Faz 4 ayrıntılı planını yaz. iyzico anahtarları gelince `php artisan bukla:iyzico-smoke` ile sandbox doğrulaması (Faz 3 açık iş).
- **Son commit:** 5a79c00
- **Uygulama yöntemi:** Native, ledger: .superpowers/sdd/2026-11-22-faz-02-sayfa-randevu/progress.md

## Fazlar

| Faz | Durum | Etiket |
|---|---|---|
| 1 Temel | tamamlandı | faz-01-tamam |
| 2 Esnaf sayfası + randevu motoru | tamamlandı | faz-02-tamam |
| 3 Ödeme | tamamlandı (sandbox doğrulaması açık) | faz-03-tamam |
| 4 Müşteri akışı | bekliyor | — |
| 5 WhatsApp | bekliyor | — |
| 6 Esnaf paneli tamamı | bekliyor | — |
| 7 Standart/Pro özellikleri | bekliyor | — |
| 8 KVKK, yasal, güvenlik | bekliyor | — |
| 9 MVP yayını (GitHub v1.0.0 + otomatik deploy) | bekliyor | — |

## Kullanıcının işleri (şirket kurulduktan sonra; geliştirme iyzico sandbox + Meta test uygulamasıyla ilerler)

- [ ] Meta Business doğrulaması + Tech Provider başvurusu
- [ ] iyzico pazaryeri başvurusu ve sorular (bireysel alt üye, tekrarlı çekim, oranlar)
- [ ] iyzico sandbox hesabı + IYZICO_API_KEY / IYZICO_SECRET_KEY / IYZICO_MERCHANT_ID anahtarlar.env'ye (Faz 3 Task 11 için; pazaryeri + Abonelik eklentisi açık olmalı)
- [ ] Marka adı + alan adı
- [ ] Avukat: yasal metin şablonları (Faz 8 öncesi)

## Notlar / yarım kalanlar

- Faz 3 açık iş: iyzico sandbox doğrulaması yapılmadı (anahtar yok). Doğrulanacaklar: form sonucunda paymentTransactionId, reddedilen kartın yanıt biçimi, onaylanmış kalemin iadesi, iyziCommissionFee birimi, abonelik eklentisi + fiyat planı fiyat biçimi + abonelik yanıt biçimi, aynı üründe paket değiştirme, yeniden denemenin aynı orderReferenceCode'u kullanması, iyzico form JS'inin pencere içinde çalışması.
- Faz 3 ertelenen küçükler: ledger'daki "minor (deferred)" satırları (M1, M2, M4, M5, M7, M8, M10).
- Karar bekleyen: küçük kaporalarda Profesyonel paketin %3 kesintisi iyzico ücretinin (~%2,99 + ₺0,25) altında kalabilir.

- Faz 2 sonrası ekler (kullanıcı kararı 2026-11-22): randevu kötüye kullanım sınırları işletme ayarı oldu (59a6203); esnaf tema rengi listesi Claude tarafından belirlendi (tokens.json color.tenantThemes, 8 renk) ve Sayfam'a eklendi.
- Superadmin hesabı açıldı (superadmin@example.com); ilk girişte MFA kurulacak.
