# Güncel durum — 26 Kasım 2026

Tedarikçi/karşılamacı atama ve ödeme bağlantısı, firma veritabanında kalıcı plan kartları, mesafeyi dikkate alan tahmini planlama, dövizli transfer/hakediş ve özel XLSX çıktıları eklendi. Ayrıntılı kullanım ve sınırlar [YAYIN_PAKETLERI.md](YAYIN_PAKETLERI.md) içindeki 26 Kasım bölümündedir.

U-ETDS ve WhatsApp canlı testleri kullanıcı isteğiyle kapsam dışıdır. API erişimleri, hosting ve mağaza/gerçek cihaz kurulumu bekleyen işlerdir. Aşağıdaki eski tarihli notlar tarihçe olarak korunmuştur.

# Çalışma notlarının durumu — 25 Kasım 2026

Güncel uygulama kapsamı, test sonuçları ve kalan dış bağımlılıklar [YAYIN_PAKETLERI.md](YAYIN_PAKETLERI.md) içindeki “25 Kasım 2026” bölümündedir. Aşağıdaki özgün talep listesi tarihçe olarak korunmuştur; tek başına açık iş listesi değildir.

Bu turda cari/transfer bağlantısı, fiyat motoru, kasa ve şoför hesapları, dosya arşivi/son tarih uyarıları, CSV/XLSX aktarımı, CMS, uçuş servis ayarları, PWA ve mobil altyapı tamamlandı ve yerelde doğrulandı.

Açık kalanlar: gerçek uçuş sağlayıcısı anahtarıyla doğrulama; U-ETDS gerçek servis gönderimi; hosting ve üretim kurulumu; Expo/FCM/APNs/mağaza yapılandırması ve gerçek cihaz testleri. CMS kayıtlarının tanıtım ana sayfasındaki ayrı görsel alanlara otomatik yerleştirilmesi mevcut CMS kapsamına dahil değildir. Ayrıntılı sınırlar yayın belgesinde yazılıdır.

## Yeni referansların entegrasyonu

Operasyon ve muhasebe örnekleri için yeni ekranlar eklendi. Uygulanan akışlar, döviz kapsamı ve henüz eklenmeyen tedarikçi/karşılamacı akışı yayın belgesindeki “Operasyon ve muhasebe referans ekranları” bölümündedir. Son doğrulama: 86 backend testi / 435 assertion; tarayıcıda yeni ekranlar ve dar ekran kontrolü başarılı.

## Özgün notlar

peki canlıya çıkmadan önce kapanması gereken pakete girmemesi gerkeen dosya var mı? .git klasörü boş mu sürüm kontrolümüz var mı? kök dizininde eski yinelenen kopya var mı? testimz var mı? scheduler kurulumu belgelenmiş mi? kuyruk var mı? db yetki ayrımı var mı? yedekleme geri yükleme otomasyonu var mı? log kayıtlarımız görünen bir deploy sorunumuz var mı? database seeder doğru çalışıyor mu? kullanıcı adı doğrulaması doğru mu? şifre değişince eski otrumlar kapasnın. kullanıcı kendi şifresini değiştirebilsin. giriş yalnızca ip bazlı olsun her kullanıcı max iki ip'den girebilsin. süresi dolan token temizliği zamanla. csp başlığı yok. platform yönetimi tek rol olarak oluştur. app:produciton-readiness eksik kontrol ediyor. kvv eksik. iş mantığında şoför araç çakışma kontrolü yok. bildirimler tek yönlü onu çift yönlü yapalım. hatalı durum geri alınamıyor. operatör düzenlemeleri iz bırakmıyor. iş açarken fiyat girilemiyor bunu sadece admin görebilmeli. web sayfalamada eksik kalmasın. konum takibi çalışıyor mu kontrol et. araç gider kaydı düzenlenemiyor silinemiyor kotnrol et. raporlar yalnızca günlük onu haftalık aylık ve yıllık yapalım. eksik özelliklerimiz gidiş dönüş / tekrarlı transfer, toplu içe aktarım ( geçmiş transferleri içeri aktarmak için), dış sistemlerden iş alma apisi webhook'u, müşteriyi sms/whatsapp bilglendirme. şoför belge ve araç muayane/sigorta bitiş uyarıları. şoför kazanç/nakit teslim takibi. uedts bildirim alanı. web panelinde common.js ve mobildeki demo adresler kayıtlı yer olarak sabit kodlarnmış firmaya özel kayıtlı yer yönetimi yok. pwa manifes ve service worker yok. mobil uygulamada push şartı sert olsun mecburi olsun. app.jsonda eas project ıd yok. çevrimdışı zayıf bağlantı desteği yok. navigasyon kütüphanesi yok bileşenler ayrılmış test yok.
