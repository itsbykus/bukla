# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Aktif faz:** Faz 1 tamamlandı → Faz 2 onay bekliyor
- **Faz durumu:** DUR, kullanıcıdan "devam" bekleniyor
- **Aktif plan dosyası:** `docs/superpowers/plans/2026-11-22-faz-01-temel.md`
- **Son tamamlanan görev:** Faz 1 tamamlandı (Task 1–8 + inceleme düzeltmeleri)
- **Sıradaki adım:** Kullanıcı onayı bekleniyor → "devam" gelince Faz 2 planı yazılacak (docs/superpowers/plans/2026-11-22-faz-02-sayfa-randevu.md)
- **Son commit:** d5e0e2d
- **Uygulama yöntemi:** Native (executing-plans). Faz 1 kayıt defteri kapatıldı; kararlar git geçmişinde ve yol haritasında.

## Fazlar

| Faz | Durum | Etiket |
|---|---|---|
| 1 Temel | tamamlandı | faz-01-tamam |
| 2 Esnaf sayfası + randevu motoru | onay bekliyor | — |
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
- Faz 1 inceleme kararı bekleyen: M6, askıya alınan esnafın yeni işletme açabilmesi (engellensin mi?)
- Superadmin hesabı henüz oluşturulmadı: `php artisan platform:superadmin <e-posta>`
