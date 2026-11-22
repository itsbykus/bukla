# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Aktif faz:** Faz 2: Esnaf sayfası + randevu motoru
- **Faz durumu:** DURAKLATILDI. Bukla marka paketi `marka/bukla` dalında tamamlandı (10 adım), kullanıcının birleştirme onayı bekleniyor. Onaydan sonra `main`'e birleştir, Faz 2 Task 7 ile devam et (ilk iş: personel limiti yarış durumu).
- **Aktif plan dosyası:** `docs/superpowers/plans/2026-11-22-faz-02-sayfa-randevu.md`
- **Son tamamlanan görev:** Faz 2 Task 6 (personel + hizmet ekranları)
- **Sıradaki adım:** Faz 2 Task 7 / Step 1 (randevu + müşteri ekranları) — araya kullanıcı isteği: marka paketi (bukla)
- **Son commit:** a9ffa6b
- **Uygulama yöntemi:** Native, ledger: .superpowers/sdd/2026-11-22-faz-02-sayfa-randevu/progress.md

## Fazlar

| Faz | Durum | Etiket |
|---|---|---|
| 1 Temel | tamamlandı | faz-01-tamam |
| 2 Esnaf sayfası + randevu motoru | uygulanıyor | — |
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
- [ ] Marka adı + alan adı
- [ ] Avukat: yasal metin şablonları (Faz 8 öncesi)

## Notlar / yarım kalanlar

- (yok)
- Superadmin hesabı açıldı (superadmin@example.com); ilk girişte MFA kurulacak.
- Faz 2'ye dönünce ilk iş: personel limiti yarış durumu (TOCTOU). Kontrol ve yazma tek transaction'da, tenants satırı FOR UPDATE ile kilitlenecek; kontrol model kaydetme hook'una taşınacak (güvenlik taraması, orta).
