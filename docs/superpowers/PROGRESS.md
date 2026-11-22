# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Aktif faz:** Faz 3: Ödeme
- **Faz durumu:** uygulanıyor (Native). Ledger: .superpowers/sdd/2026-11-22-faz-03-odeme/progress.md
- **Aktif plan dosyası:** `docs/superpowers/plans/2026-11-22-faz-03-odeme.md`
- **Son tamamlanan görev:** Faz 3 Task 11 Step 1–4 (sandbox adımları anahtar olmadığı için atlandı; E2E fake sürücüyle yapıldı)
- **Sıradaki adım:** Faz 3 Task 11 Step 5: bağımsız inceleme sürüyor. Bulgular gelince düzeltme turu (test önce), sonra etiket faz-03-tamam, PROGRESS ve DUR.
- **Son commit:** 5f9f286
- **Uygulama yöntemi:** Native, ledger: .superpowers/sdd/2026-11-22-faz-02-sayfa-randevu/progress.md

## Fazlar

| Faz | Durum | Etiket |
|---|---|---|
| 1 Temel | tamamlandı | faz-01-tamam |
| 2 Esnaf sayfası + randevu motoru | tamamlandı | faz-02-tamam |
| 3 Ödeme | bekliyor | — |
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

- Faz 2 sonrası ekler (kullanıcı kararı 2026-11-22): randevu kötüye kullanım sınırları işletme ayarı oldu (59a6203); esnaf tema rengi listesi Claude tarafından belirlendi (tokens.json color.tenantThemes, 8 renk) ve Sayfam'a eklendi.
- Superadmin hesabı açıldı (superadmin@example.com); ilk girişte MFA kurulacak.
