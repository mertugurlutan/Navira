# Güncel çalışma durumu — 7 Aralık 2026

Bu dosyanın aşağısındaki 26 Kasım ve daha eski maddeler tarihsel talep/çalışma notlarıdır; güncel açık iş listesi değildir. Doğrulanmış teknik durum için [Proje durumu](docs/PROJECT_STATUS.md), [KVKK değerlendirmesi](docs/DATA_RETENTION_AUDIT.md) ve [7 Aralık proje raporu](docs/PROJECT_REPORT_2026-12-07.md) esas alınmalıdır.

## Şu an açık olan ana işler

> Kod ve CI kapsamındaki teknik/KVKK geliştirmeleri tamamlandı. Aşağıdaki maddeler hukuki/işletmesel karar, depo sahibi ayarı veya canlı ortam gerektirdiği için açık tutulur; bunlar tamamlanmış teknik işleri yeniden açmaz.

PR #54 APP_KEY rotasyonu, PR #58 route-inventory guard, PR #59/61 eşzamanlılık, PR #63/65 readiness doğrulamaları, PR #68–#70 KVKK log/belge kontrolleri, PR #71 şifreli restore, PR #72 mobil offline/Expo CI, PR #73 saklama matrisi taslağı, PR #74 personel TOTP güvenliği ve PR #75 kapanış dokümantasyonu tamamlandı. Kod/test kapsamındaki teknik işler tamamlanmıştır. Kalanlar veri sorumlusu/hukuk/İK/muhasebe onayı, GitHub depo görünürlüğü ayarı veya canlı ortam/harici hesap bağımlılığıdır.

- [x] PR #56 ile authenticated hassas GET route envanteri middleware/controller loglarıyla karşılaştırıldı; mevcut açık uç bulunmadı ve CRM belge listesi, workspace export, araç makbuzu için test eklendi.
- [x] PR #58 ile authenticated tenant/platform GET route-inventory guard eklendi; yeni route'lar açık envanter ve audit stratejisi incelemesi olmadan CI'dan geçemiyor.
- [x] PR #63 ile aktif rezerve queue işleri backlog sayımından çıkarıldı; queue/failed_jobs tablosu ve bozuk backup/scheduler marker kontrolleri false PASS üretmeyecek şekilde düzeltildi.
- [x] PR #65 ile APP_KEY'in çözülen byte uzunluğu, gerçek HTTPS hostname ve age Bech32 recipient checksum doğrulandı.
- [x] PR #68–#70 ile erişim logu yaş raporu ve saklama sınıfları eklendi; imha kayıtları en az 3 yıl sınıfına alındı. Diğer log süreleri veri sorumlusu onayı bekliyor; otomatik prune kapalı.
- [x] PR #69 ile CRM belge türü, amaç, hukuki dayanak, saklama başlangıç/bitişi ve legal hold metadata/inceleme arayüzü eklendi; incelenmemiş veya bekletmedeki belge silinemez. [x] CRM Belge Saklama Matrisi Taslağı hazırlandı. [ ] Belge bazlı hukuki süreleri veri sorumlusu/hukuk/İK/muhasebe onaylamalı.
- [x] PR #71 ile age şifreli ve plaintext yedek setlerinden manuel DB restore ve otomatik restore-test.sh CI'da gerçek geçici age anahtarlarıyla doğrulandı; yanlış identity yıkıcı MySQL komutuna ulaşmadan reddediliyor. [ ] Üretim age identity/recipient ve off-site depolama kurulumu canlı ortamda yapılacak.
- [x] PR #54 APP_KEY rotasyon komutu ve testleri tamamlandı. [ ] Gerçek anahtarlarla rotasyon, APP_PREVIOUS_KEYS penceresi ve eski yedek restore provası canlı/izole üretim ortamında yapılacak; DB disk/TDE canlı altyapıda teyit edilecek.
- [x] PR #61 ile iki bağımsız PHP/Laravel süreci üzerinden eşzamanlı atama/pasifleştirme yarışı doğrulandı; aynı şoförün hem atanıp hem devre dışı kalması mümkün değil.
- [x] PR #74 ile firma yöneticisi ve operatör girişlerinde web/mobil TOTP zorunlu; gizli anahtar şifreli, kod tekrarı engelli, kurtarma kodları tek kullanımlık ve hash'li, reset mevcut oturumları kapatıyor. Tenant izolasyonu ve APP_KEY rotasyonu test edildi. Platform yöneticilerindeki mevcut TOTP koruması korundu; şoför/karşılama rolleri ayrı politika değerlendirmesine bırakıldı.
- [ ] Canlı geçiş öncesi `db:migrate-all --force` sonrası her mevcut firma yöneticisi/operatörü için `tenant:2fa:setup <firma-kodu> <kullanıcı-adı>` çalıştır; web ve mobil giriş ile kurtarma/reset akışını doğrula. IP bağlama, TOTP canlı geçişte doğrulanana kadar korunacak.
- [ ] GitHub deposu hâlâ public. Gitleaks tam geçmiş taraması başarılı; ancak depo görünürlüğünü Private yapmak için GitHub Settings → General → Danger Zone → Change visibility → Private adımı depo sahibi tarafından tamamlanmalı (bağlı GitHub işlemleri görünürlük ayarını değiştiremiyor).
- [x] PR #72 ile mobil zayıf bağlantı/offline cache güvenliği, 24 saat cache temizliği, Android/iOS Expo JS export ve web JS syntax CI kontrolleri eklendi. [ ] EAS project ID/credentials ile imzalı Android/iOS build, gerçek cihaz/push ve mağaza testleri harici hesaplar/gerçek API hazır olduğunda yapılacak.
- [ ] Alan adı ve hosting kararı sonrası canlı API/entegrasyon, yedekleme ve geri yükleme testlerini yapmak.

---

## Tarihsel çalışma notları

26 Kasım 2026 ve öncesindeki özgün talepler, kapsam notları ve tarihsel maddeler aşağıda korunmuştur. Bunları güncel açık iş olarak değerlendirmeden önce yukarıdaki proje durumu belgeleriyle karşılaştırın.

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
