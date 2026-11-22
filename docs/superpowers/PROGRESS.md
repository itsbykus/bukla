# İlerleme Durumu

> Bu dosya "kaldığın yerden devam et" için tek kaynaktır. Her görev bittiğinde güncellenir.

## Şu an

- **Aktif faz:** Faz 3: Ödeme (henüz başlamadı)
- **Faz durumu:** Faz 2 tamamlandı (faz-02-tamam). Faz 3 kullanıcı onayı bekliyor.
- **Aktif plan dosyası:** yok (Faz 3 planı onaydan sonra writing-plans ile yazılacak)
- **Son tamamlanan görev:** Faz 2 Task 11 (faz kapısı + inceleme düzeltmeleri)
- **Sıradaki adım:** Kullanıcı "devam" derse Faz 3 ayrıntılı planını yaz.
- **Son commit:** fc1a1f6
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
- [ ] Marka adı + alan adı
- [ ] Avukat: yasal metin şablonları (Faz 8 öncesi)

## Notlar / yarım kalanlar

- Faz 2 sonrası ekler (kullanıcı kararı 2026-11-22): randevu kötüye kullanım sınırları işletme ayarı oldu (59a6203); esnaf tema rengi listesi Claude tarafından belirlendi (tokens.json color.tenantThemes, 8 renk) ve Sayfam'a eklendi.
- Superadmin hesabı açıldı (superadmin@example.com); ilk girişte MFA kurulacak.
