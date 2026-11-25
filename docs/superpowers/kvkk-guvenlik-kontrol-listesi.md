# KVKK ve güvenlik kontrol listesi (Faz 8)

> Durum değerleri: **kodda** (yapıldı, testle korunuyor), **kullanıcı işi** (şirket, avukat, resmî başvuru), **Faz 9** (yayına çıkarken yapılır), **bilinen sınır** (bilerek bırakıldı).
> Tarih: 2026-11-24. Kaynak: tasarım §3, §12, §13, §14, §17.

## Yasal metinler ve onaylar

| Madde | Spec | Durum | Kanıt |
|---|---|---|---|
| Yasal metinler tek kayıt defterinde, ülke/dil yolu ve sürümle | §3, §12 | kodda | `config/legal.php`, `app/Legal/LegalDocuments.php`, `LegalPagesTest` |
| Bütün metinler **taslak**, başta görünür taslak satırı | §3 | kodda | `LegalPagesTest::marks drafts` |
| Avukat kontrolü: kullanım şartları, platform aydınlatma metni, veri işleme sözleşmesi, çerez politikası, müşteri aydınlatma metni, mesafeli satış, ön bilgilendirme | §3, §17 | kullanıcı işi | `resources/views/legal/tr/tr/*` ; onaydan sonra `LEGAL_DRAFT=false` ve sürüm artışı |
| Platformun şirket bilgileri (unvan, adres, KVKK e-postası) | §3 | Faz 9 | `.env`: `LEGAL_COMPANY_NAME`, `LEGAL_COMPANY_ADDRESS`, `LEGAL_COMPANY_EMAIL` (şimdilik köşeli parantezli yer tutucu) |
| Esnaf kaydında kullanım şartları + veri işleme sözleşmesi onayı, sürüm + zaman + IP | §14 | kodda | `TenantRegistrationTest::requires accepting the terms to register` |
| Satışta mesafeli satış + ön bilgilendirme onayı, metnin tam kopyası ve sürümü siparişte | §3, §7 | kodda | `PaidBookingSheetTest` (sürüm, eski siparişte metin değişmez) |
| Paket ve üyelik için ayrı sözleşme dili; üyeliğin kendiliğinden yenilenmediği | §5, §10 | kodda | `MembershipTest::describes membership renewal…` |
| Başlamamış üyelik ayının iadesi, başlamış ayın iade edilmemesi | Faz 7 devri | kodda | `MembershipTest::refunds a membership period that has not started` |
| Dijital içerikte cayma hakkının kalkması (m.15/ğ) | §3 | kullanıcı işi | Metin yazıldı, avukata sorulacak |
| Üyeliğin aylık yenileme linkiyle tahsili için sözleşme maddesi | §10 | kullanıcı işi | Metin yazıldı, avukata sorulacak |

## Aydınlatma, açık rıza, çerez

| Madde | Spec | Durum | Kanıt |
|---|---|---|---|
| Platformun aydınlatma metni `/yasal/aydinlatma` | §14 | kodda | `LegalPagesTest` |
| Esnaf adına müşteri aydınlatma metni `/{slug}/kvkk` (alt alan adı ve kendi alan adında `/kvkk`) | §14 | kodda | `LegalPagesTest::fills the customer notice…` |
| Randevu penceresinde (ödemesiz randevuda da) aydınlatma linki | §7 adım 4 | kodda | `LegalPagesTest::links the customer notice from the booking details step…` |
| Esnaf sayfası ve Randevularım altbilgisinde aydınlatma + çerez linki | §14 | kodda | `LegalPagesTest::links the notices from public pages` |
| Açık rıza: işlemler sözleşme, hukuki yükümlülük ve meşru menfaate dayanıyor; ayrı açık rıza metni yok | §3 | kullanıcı işi | Avukata sorulacak: danışan notlarındaki sağlık verisi (KVKK m.6) için esnafın açık rıza alması gerekir mi |
| Çerez: izleme çerezi yok, tercih penceresi yok; herkese açık sayfalar yalnızca izin listesindeki çerezleri koyar | §14 | kodda | `LegalDocuments::cookies()`, `LegalPagesTest::sets only allowed cookies on public pages` |
| Yazı tipleri kendi sunucumuzdan (Google Fonts'a çalışma anında bağlantı yok) | §19 | kodda | Faz 1 |

## İlgili kişi hakları ve saklama

| Madde | Spec | Durum | Kanıt |
|---|---|---|---|
| Erişim: Randevularım'dan doğrulanmış telefonla veri indirme (JSON), yalnızca o işletmenin kayıtları | §14 | kodda | `MyBookingsTest::downloads the verified customer's data`, `CustomerPrivacyTest::exports only this tenant's records…` |
| Silme talebi: Randevularım'dan, müşteri başına tek açık talep, sahibe bildirim | §14 | kodda | `MyBookingsTest::asks for erasure once` |
| Esnaf talebi 30 gün içinde siler (anonimleştirir) ya da sebeple reddeder; müşteri detayından doğrudan silme | §14 | kodda | `DataRequestPanelTest`, `CustomerDetailTest::erases a customer from the detail page` |
| Gelecek randevu ya da kalan seans varken silme yapılmaz, sebebi söylenir | §14 | kodda | `CustomerPrivacyTest::refuses…`, `DataRequestPanelTest::explains why erasure is refused` |
| Anonimleştirmede tutarlar, siparişler, muhasebe ve onay IP'si kalır (metinlerde yazıyor); müşteriyi adıyla anan panel bildirimleri silinir | §14 | kodda | `CustomerPrivacyTest::anonymizes only this tenant's customer…`, `…deletes panel notifications that name the erased customer` |
| 30 günü geçen talepler superadmin'de | §14 | kodda | `DataRequestPanelTest::shows overdue requests to the superadmin` |
| Veri indirme ve silme talebinde istek sınırı (telefon başına saatte 5) | §13 | kodda | `MyBookingsTest::limits privacy actions per phone` |
| Danışan notlarının metni indirmede yok, yalnızca sayısı ("esnafa başvur") | §14 | kullanıcı işi | Avukata sorulacak: erişim hakkı için yeterli mi |
| Saklama: müşteri mesajları 24 ay, bildirimler 12 ay, günlük temizlik; işlem geçmişi silinmez | §14 | kodda | `bukla:prune` (her gün 04.00), `CustomerPrivacyTest::prunes old messages and notifications` |
| Muhasebe kayıtları 10 yıl | §14 | kodda | Silinmez; anonimleştirmede kalır |
| Silinen müşterinin adı personelin Google Takvimi'ndeki eski etkinliklerde kalıyor | §8 | bilinen sınır | Personelin kendi takvimi; esnaf elle siler |

## Roller, sözleşmeler, resmî işler

| Madde | Spec | Durum | Kanıt |
|---|---|---|---|
| Esnaf veri sorumlusu, platform veri işleyen; veri işleme sözleşmesinde ve aydınlatma metinlerinde | §14 | kodda | `veri-isleme`, `aydinlatma`, `musteri-aydinlatma` metinleri |
| Yurt dışı aktarım (Hetzner, Almanya/Finlandiya): standart sözleşme + 5 iş günü içinde Kurul'a bildirim | §3 | kullanıcı işi | Şirket kurulunca |
| Yapay zekâ ile WhatsApp randevusu (Faz 10): esnafın numarasına yazan müşterinin mesajları Anthropic'e (ABD) gider. Müşteri aydınlatma metnine ve yurt dışı aktarım bildirimine eklenmeli; Anthropic ile veri işleme sözleşmesi | §3, §14 | kullanıcı işi | Mesaj gövdeleri şifreli (`AiMessage`), `bukla:prune` ile silinir, müşteri silinince konuşma da silinir (`CustomerPrivacyTest`); model not, ödeme ve başka müşteri görmez (`BookingAssistantTest`) |
| Paraşüt (Faz 10 e-arşiv): müşteri adı, e-postası, telefonu esnafın Paraşüt hesabına gider | §14 | kullanıcı işi | Esnafın kendi hesabı; müşteri aydınlatma metnine "fatura için muhasebe yazılımı" alıcısı eklenmeli |
| VERBİS kaydı (platform ve gerekiyorsa esnaflar için bilgilendirme) | §14 | kullanıcı işi | Avukat |
| ETBİS ve aracı hizmet sağlayıcı yükümlülükleri | §17 | kullanıcı işi | Avukat |
| Alt işleyenlerle sözleşmeler (iyzico, Meta, Google, Hetzner, e-posta sağlayıcısı) | §14 | kullanıcı işi | Şirket kurulunca |
| Esnaf hesabının kapatılması: panelde düğme yok, destek talebiyle elle yapılır (metinlerde böyle yazıyor) | §14 | bilinen sınır | Kapatma adımları (verilerin silinmesi/anonimleştirilmesi) Faz 9'da yazılacak |
| Şartlar değişince hesap sahibine bildirim ya da yeniden onay | §14 | bilinen sınır | Sürüm kullanıcıda saklanıyor; bildirim sonra |

## Güvenlik

| Madde | Spec | Durum | Kanıt |
|---|---|---|---|
| Kiracılar arası ayrım: global scope + FORCE RLS + bileşik FK | §13 | kodda | `RlsCoverageTest` (yeni tablolar: `data_requests`, `support_tickets`, `support_messages`) |
| Rollback sonrası kiracı ayarı PHP durumuyla eşit (M2) | §13 | kodda | `HardeningTest::restores the tenant setting after a rolled back transaction` |
| Şifreli alanlar: danışan notları, IBAN, TCKN, VKN, kendi iyzico anahtarları, WhatsApp ve Google token'ları | §13 | kodda | `encrypted` cast; ekranlarda gösterilmez |
| Superadmin'de 2FA zorunlu | §13 | kodda | Faz 1 |
| Esnaf sahibinde 2FA: ödeme bilgisi girmeden önce ve ondan sonra her girişte zorunlu; personel ve yeni sahip için değil | §13 | kodda | `OwnerMfaTest` |
| İstek sınırları: giriş, kayıt, parola sıfırlama (Filament), OTP, ödeme dönüşleri, webhook'lar, KVKK eylemleri, destek talebi; yazma yapan her kendi rotamızda throttle | §13 | kodda | `RateLimitCoverageTest`, `PhoneVerificationTest`, `SupportTest::limits ticket creation` |
| İşlem geçmişi veritabanında salt-ekleme (M12) | §12 | kodda | `HardeningTest::blocks updating or deleting audit rows…` |
| Esnafın gözünden görüntüleme: yalnızca superadmin, başlangıç/bitiş/değişen her Eloquent kaydı (alan adlarıyla, değersiz) işlem geçmişinde, şerit ve "Çık"; menüdeki "Çıkış" da yalnızca görüntülemeyi bitirir; sahibin kendi cihazlarındaki oturumu bozulmaz | §12 | kodda | `ImpersonationTest` (toplu sorgu güncellemeleri kaydedilmez: bilinen sınır) |
| Gözünden görüntülemede push aboneliği kaydedilmez, 2FA sorulmaz | §12 | kodda | `ImpersonationTest`, `OwnerMfaTest` |
| Superadmin ekranları: siparişler, iadeler, aktarımlar, abonelikler, WhatsApp bağlantıları, işlem geçmişi, destek, KVKK talepleri, yasal metinler | §12 | kodda | `AdminPaymentsTest`, `AdminLogsTest`, `SupportTest`, `DataRequestPanelTest` |
| Superadmin sipariş listesinde müşteri iletişim bilgisi yok | §14 | kodda | `AdminPaymentsTest::hides customer contact details` |
| Gizli değerler `.env`'de, git dışında | §13 | kodda | `.gitignore` |
| Yedekleme ve geri yükleme denemesi | §13 | Faz 9 | Sunucu kurulumu |
| Hata takibi aracı | §13 | Faz 9 | Builder kararı |
