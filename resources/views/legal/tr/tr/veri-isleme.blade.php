{{-- TASLAK — avukat kontrolü. Plain text, unescaped here on purpose: always shown escaped ({{ }}). Tenant (controller) ↔ platform (processor), spec §14. --}}
VERİ İŞLEME SÖZLEŞMESİ

Taraflar: {!! $platform !!} hizmetini kullanan işletme ("veri sorumlusu") ve {!! $company['name'] !!} ("veri işleyen").

1. Konu
Veri işleyen, veri sorumlusunun müşterilerine ait kişisel verileri yalnızca {!! $platform !!} hizmetinin sunulması için, veri sorumlusu adına ve onun talimatlarıyla işler: randevu ve satış kayıtları, ödeme altyapısı, mesaj gönderimi, saklama.

2. Veri sorumlusunun yükümlülükleri
- Müşterilerini aydınlatır. {!! $platform !!}, işletme adına bir müşteri aydınlatma metni hazırlar; içeriğinin doğruluğundan veri sorumlusu sorumludur.
- Özel nitelikli verileri (ör. sağlık bilgisi içeren danışan notları) yalnızca KVKK m.6'daki şartlarla işler.
- İlgili kişi başvurularını yanıtlar. {!! $platform !!} bunun için "Randevularım" üzerinden talep alma, veri indirme ve anonimleştirme araçlarını sağlar.
- Gerekiyorsa VERBİS kaydını yapar.

3. Veri işleyenin yükümlülükleri
- Verileri talimat dışında, kendi amaçları için işlemez, satmaz, pazarlamada kullanmaz.
- KVKK m.12 uyarınca teknik ve idari tedbirleri alır: işletmeler arası veri ayrımı (satır seviyesinde güvenlik), şifreli notlar ve anahtarlar, iki aşamalı doğrulama, işlem kayıtları.
- Destek amacıyla işletmenin panelini görüntülediğinde bunu işlem geçmişine kaydeder.
- Bir veri ihlalini öğrenince veri sorumlusuna gecikmeden bildirir.
- Alt işleyenler: iyzico (ödeme), Meta Platforms (WhatsApp), Google (takvim, işletme bağlarsa), Hetzner (sunucu, Almanya ve Finlandiya), e-posta sağlayıcısı. Yurt dışı aktarım KVKK m.9 uyarınca standart sözleşmeyle yapılır.

4. Süre ve sona erme
Sözleşme hesap açık kaldıkça sürer. Hesap, veri sorumlusunun destek talebiyle kapatılır. Hesap kapanınca veriler, yasal saklama süresi olanlar ({!! $retention['accounting_years'] !!} yıl) dışında silinir ya da anonimleştirilir.
