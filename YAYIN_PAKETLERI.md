# Artius Transfer yayın paketleri

Yayınlanacak dört bileşen vardır:

- `marketing-site/`: Ayrı hosta yüklenen tanıtım sitesi, arka plan görseli ve gizli blog/modül taslakları.
- `web/`: Web uygulaması, firma girişi ve tüm web modülleri. `index.html` ve `login.html` giriş ekranıdır; modüller `/app/` altındadır.
- `mobile/`: Expo ile Android ve iOS için kullanılan mobil uygulama. Mevcut mobil modüller burada kalır.
- `backend/`: Laravel API, veritabanı migration'ları ve sunucu tarafı işlemleri.

## Web yayını

Tanıtım sitesi ve web uygulaması aynı sunucuda yayınlanır. Uygulama Laravel `backend/public/` document root'undan servis edilir; `marketing-site/index.html` ana sayfa, `backend/public/login.html` ise görünür web kökündeki giriş dosyasıdır. Tanıtım sayfasındaki tüm giriş düğmeleri `/login.html` dosyasına gider; demo düğmesi `?demo=1` parametresini taşır. Aynı hostta uygulama `/app/` altından ve API `/api/v1` altından açılır. `/giris` eski adresi `/login.html` dosyasına yönlenir. Telefon ve ajans bağlantıları hazırdır; e-posta adresi eklenmedi. Blog ve `pages/` altındaki taslaklar menüye bağlanmamış ve `noindex,nofollow` işaretlidir.

Laravel document root `backend/public/` olur. `backend/public/index.html`, `site.css`, `site-config.js`, `site.js` ve `assets` tanıtım sitesine; `backend/public/app` web uygulamasına symlink ile bağlanır. `backend/public/login.html` web giriş HTML'sinin sunucu kökündeki kopyasıdır; bu nedenle bağlantı Laravel rotasına veya `/app/login.html` yoluna bağımlı değildir. `/giris` eski adresi `/login.html` dosyasına yönlendirir. Web uygulamasının `web/app/config.js` içindeki `API_BASE` değerini değiştirmen gerekmez; aynı sunucudaysa `/api/v1` kullanılır. Tanıtım web paketi, uygulama web paketi ve mobil uygulama kaynak klasörleri ayrı kalır; web ve API tek sunucu alan adından yayınlanır.

## Mobil yayın

Android/iOS paketleri için yalnızca `mobile/` içindeki Expo projesini kullan. `mobile/RELEASE_CHECKLIST.md` içindeki EAS, üretim API adresi, push bildirim ve mağaza hesabı adımları tamamlanmadan üretim paketi alma.

Web görünümü ile mobil kaynaklar ayrı klasörlerde tutulur. Web arayüzünü düzenlemek mobil uygulamanın modüllerini silmez veya değiştirmez.

## Web CRM genişletmesi — 24 Kasım 2026

Aktif yerel proje `/Applications/XAMPP/xamppfiles/htdocs/Mert/transfer-frontend/transfer-frontend` dizinidir. Yerel sunucu `http://127.0.0.1:8000` adresinde bu projenin `backend/public` klasörünü servis eder.

- Web menüsü operasyon, iş/filo, sistem, finans/rapor ve bağlantılar altında gruplandı.
- Cariler, ülkeler/şehirler/ilçeler, bölgeler, para birimleri, cari/araç/işlem kategorileri, ürünler, kaynaklar, cezalar ve bakım türleri için firma bazlı kayıt yönetimi eklendi. Arama, sayfalama, düzenleme, silme ve aktif/pasif durumu desteklenir.
- Lokasyon ve buluşma noktaları mevcut `places` tablosunu kullanır; transfer adres önerilerinde aynı kayıt görünür. Kayıtlı konumlara şehir/ilçe/bölge bağlantısı ve elle koordinat girişi eklenmiştir.
- Araç ve şoför listelerinde arama/sayfalama ve yöneticilere özel “Kart detayları” bulunur. Bu ek kartlar cari bağlantısı, belge tarihleri ve ilgili ruhsat/ehliyet/banka bilgilerini tutar. Mobil API cevaplarına kişisel profil alanları eklenmez.
- Firma ayarları, salt okunur operasyon durumları, başarılı yönetim işlemlerinin kayıtları ve kuyruk üzerinden push duyurusu ekranı eklendi. İşlem kaydı yalnızca bu genişletmeden sonraki başarılı işlemleri kapsar; form gövdeleri/parolalar tutulmaz.
- Push için çalışan queue worker ve kayıtlı cihaz gerekir. Servis kabul bilgisi cihazda teslim/okunma kanıtı değildir. Gerçek bildirim gönderilerek test yapılmadı; testlerde HTTP ve kuyruk sahte servislerle doğrulandı.

Kurulum: `backend/` altında `php artisan db:migrate-all --force`. Yalnız demo firmasına eksik örnek tanımları eklemek için `php artisan crm:seed-demo`; mevcut kayıtları değiştirmez. Demo girişi `demo@demo` / `demo1234`.

24 Kasım ilk tesliminin kapsam sınırları (aşağıdaki 25 Kasım güncellemesiyle bir bölümü tamamlandı): katalog fiyatları/kurları bilgilendirme amaçlıdır; otomatik fiyat motoru ya da muhasebe hareketi üretmez. Cari kartları mevcut transfer finans hareketleriyle henüz ilişkilendirilmez. Belge tarihleri saklanır; dosya/fotoğraf yükleme ve bu yeni alanlar için otomatik son-tarih bildirimi eklenmedi. Rakip menüsünde görülen fiyat kuralları, kasa/cari ekstreleri ve web içerik CMS ekranları bu pakette uygulanmadı. Otomatik U-ETDS gönderimi için sağlayıcı erişimi halen gerekir.

Doğrulama: 71 backend testi / 330 assertion; web modüllerinin liste/form açılışları, bölge ekleme-düzenleme-yenileme-silme, filo detay formları, dar ekran ve mobil önizleme kontrolleri gerçek tarayıcıda kontrol edildi. `mobile/` bu geliştirmede değiştirilmedi.


## 25 Kasım 2026 — yerel demo tamamlama

Kullanıcı kararı: henüz sunucu/hosting yok; firma tarafından verilen kullanıcı adı ve parola ile giriş devam eder. Canlı dış servis veya mağaza yayını yapılmadı.

Tamamlananlar:
- Transfer–cari, çıkış/varış bölgesi ve araç kategorisi bağlantıları; transfer başına şoför hakedişi.
- Bölge/araç/tarih bazlı TRY tarifeleri, sabit/yüzdesel ve gece/kişi sayısı fiyat kuralları. Otomatik fiyat sunucuda hesaplanır; tahsilatın altına fiyat düşürülemez.
- Cari alacak/borç, tahsilat/ödeme, şoför kazanç/nakit tahsil/nakit teslim/hakediş ödemesi. Tekrarlanan istek aynı hareketi üretmez; düzeltme gerekçeli ters kayıtla yapılır. Eski transfer tahsilatları toplamda korunur; eski hareketler için yöntem/tarih ayrıntısı uydurulmaz.
- Firma bazlı özel PDF/JPG/PNG/WEBP belge yükleme, yetkili indirme ve silme; belge tarihlerinden 30 gün öncesine kadar panel uyarıları. `crm:check-documents` tüm firmalarda çalışır; scheduler günlük 08:00 kontrol eder. Bu uyarılar SMS/push gönderildiği anlamına gelmez.
- CSV/XLSX ilk sayfa aktarımı: 500 satır sınırı, ön kontrol, satır hataları, tek işlemde kayıt ve `import_key` ile tekrarları atlama. CSV şablonu ekranda indirilir. Tarihler saat dilimi içeren metin olmalıdır; Excel seri tarih hücreleri desteklenmez. Geçmiş işlerde oluşturuldu/tamamlandı/iptal durumları desteklenir; otomatik sürücü ataması veya bildirim yapılmaz.
- İçerik CMS: taslak/yayın, tür ve slug yönetimi. Aktif yayımlanmış içerikler `/content/{firma-kodu}` ve `/content/{firma-kodu}/{slug}` adreslerindedir. Gövde güvenli düz metindir. İçerik türleri tanıtım ana sayfasındaki slider ve diğer alanlara otomatik yerleştirilmez.
- Firma servis ayarlarında şifreli AirLabs anahtarı ve U-ETDS firma bilgileri. Anahtarlar arayüze geri gönderilmez. AirLabs uçuş sorgusu 15 dakika önbelleklidir; uçuş tarihi ve havalimanı kullanıcı tarafından karşılaştırılmalıdır. Anahtar yoksa açık hata gösterilir, demo canlı veri üretilmez. U-ETDS için yalnızca erişim bilgisi saklama hazırdır; gerçek servis gönderimi ve doğrulaması tamamlanmış değildir.
- PWA manifest, 192/512 PNG ikonları ve bağlantı yok sayfası. API/kişisel veriler service worker önbelleğine alınmaz.
- Mobilde bileşen/stil/tip/API ayrımı, rol bazlı sekme geçmişi ve Android geri navigasyonu, GET için sınırlı ağ yeniden denemesi. Yazma istekleri otomatik tekrarlanmaz. Aktif oturumdaki son günlük iş listesi SecureStore ile kullanıcı/firma/tarih bazında 24 saat saklanır; çıkışta temizlenir. Çevrimdışı yeni oturum veya işlem kuyruğu yoktur.
- Yedek arşivi merkezi `storage/app` yanında firma `storage/tenant*/app` belgelerini de içerir. Yeni arşiv `backend/storage` altına açılır; canlı dosyaların üzerine doğrudan açmadan önce ayrı dizinde doğrulanmalıdır. Geri yükleme testi yalnız kendisinin oluşturduğu benzersiz geçici veritabanlarını siler.

Doğrulama: 80 backend testi / 399 assertion, 4 mobil testi ve TypeScript kontrolü başarılı. Gerçek Chrome'da 10 yeni modül, transfer finans formu, yeni transfer alanları, eksik uçuş anahtarı mesajı ve PWA çevrimdışı sayfası doğrulandı; JavaScript hatası yok. Merkezi veritabanı ve dört firma veritabanı yedekten geçici veritabanlarına başarıyla geri yüklendi. Android ve iOS Expo JS paketleri derlendi; bunlar imzalı APK/IPA veya cihaz testi değildir.

Dış erişim bekleyenler: hosting/domain/HTTPS, gerçek Expo EAS project ID, FCM/APNs ve mağaza hesapları, AirLabs hesabı/API anahtarı ve kullanım koşullarının seçilecek plana uygunluğu, firma U-ETDS erişimi/servis sözleşmesi. Gerçek cihaz push/konum ve üretim sunucusundaki scheduler/queue/izleme testleri canlı ortam sağlandığında yapılmalıdır. Bu maddeler tamamlanmadan üretime hazır onayı verilmez.


## Operasyon ve muhasebe referans ekranları — 25 Kasım 2026

Yerel web uygulamasına yeni menüler eklendi:

- **Operasyonlar** (`#crm/operations`): saat gruplu liste, en fazla 93 günlük tarih aralığı, hızlı tarihler, arama, atanmamış/gecikmiş/yaklaşan/telefonu olmayan filtreleri, sayfalama, sütun seçimi, yoğunluk, kullanıcıya ve firmaya özel tarayıcıda kayıtlı görünümler, otomatik yenileme, CSV dışa aktarım ve görüntülenen sayfanın yazdırılması. İş seçimi ve toplu şoför ataması gerçek API üzerinden çalışır. Klasik transfer ekranı ayrıca korunur.
- **Operasyon planlama / Manuel operasyon**: grup sayısı, çalışma süresi ve işler arası boşluğa göre deterministik öneri; kart ekleme/kaldırma, sürükleyerek veya düğmeyle taşıma, operasyon grubu bazlı iş havuzu. Plan kartları oturumluk taslaktır. Atamalar kalıcıdır. Test modu hiçbir atama yapmaz. Trafik, yol mesafesi veya yapay zekâ hizmeti kullanılmaz. Toplu atamada bir iş başarısızsa tüm grup geri alınır ve bildirim gönderilmez.
- **Bekleyen talepler**: yeni iş formunda talep seçimi, onay ve gerekçesiz silme yerine mevcut iptal akışı; onaylanmadan şoför ataması yapılamaz. İptal ve onaylar işlem geçmişinde korunur.
- **Şoför operasyon özeti / Şoför ve araç raporları**: seçili tarih aralığında kaynak başına işler, durumlar ve yöneticilere özel finans alanları; CSV çıktı.
- **Alacak ve verecek / Kasa / Muhasebe ve cari raporları**: TRY, USD, EUR, GBP ayrı bakiye kartları; arama, tarih/döviz/işlem filtreleri, sayfalama, CSV çıktı, referans ve fatura numarası. Transfer alacakları ve tamamlanan işlerden şoför hakedişleri mevcut verilerden türetilir. Muhasebe raporu filtrelenen hareketlerin tahsilat/ödeme/net toplamlarını verir; üst bakiye kartları tüm dönemlerin net cari bakiyesidir. Şoförün aldığı nakit teslim edilene kadar firma kasasına giriş sayılmaz.

Döviz kapsamı: USD/EUR/GBP yalnız manuel cari hareketlerinde desteklenir. Transfer tarifeleri, fiyatları ve şoför hakedişleri TRY olarak kalır; otomatik kur dönüşümü yapılmaz. Manuel alacak/verecek satırları kaynak hareketlerdir; tahsilat sonrası net durum bakiye kartı ve cari raporundan izlenir. Fatura numarası alanı elektronik fatura üretmez.

Referans görüntülerdeki tedarikçi/karşılamacı bazlı ayrı atama ve ücret akışı bu güncellemede eklenmedi. Mozio/APL iş çekme ve otomatik WhatsApp gönderimi için de ilgili servis sözleşmeleri ve kimlik bilgileri verilmedi; çalışmayan gönderim düğmeleri veya sahte başarı durumları eklenmedi. Mevcut sağlayıcıya bağlı mesajlaşma ve uçuş ekranları korunur. Excel dışa aktarım yerine Excel'de açılabilen UTF-8 CSV sağlanır; CSV/XLSX içe aktarım önceki modülde sürer.

Durum geri alma işleminde eski olay sıralamasından kaynaklanan hata düzeltildi: her zaman son iki olay ID sırasıyla değerlendirilir.

Bu güncellemenin doğrulaması: 86 backend testi / 435 assertion başarılı. Chrome üzerinde operasyonlar, otomatik/manuel planlama, bekleyen talepler, şoför özeti, alacak–verecek, kasa, muhasebe/cari/araç raporları ve yeni hareket formu açıldı; test modunda atama düğmeleri devre dışı kaldı. 1440px ve 390px ekran görüntüleri incelendi; JavaScript hatası görülmedi. Gerçek dış mesaj gönderilmedi.


## 26 Kasım 2026 — kalan yerel akışların tamamlanması

Bu bölüm önceki teslimdeki tedarikçi/karşılamacı, geçici plan ve yalnız TRY transfer sınırlarını günceller. Kullanıcının talebiyle U-ETDS ve WhatsApp canlı testleri yapılmadı. Mozio/APL ve uçuş sağlayıcı API erişimlerinin henüz bulunmadığı teyit edildi.

- Operasyon satırındaki **Hizmetler** düğmesinden tedarikçi ve karşılamacı carisi, hizmet bedeli, para birimi ve not kaydedilir. Alacak–verecek ekranında kalan hizmet borcu oluşur. Ödeme kalan tutarı aşamaz; tekrarlanan istek ikinci ödeme üretmez. Ödenmiş hizmetin tutarı/cari/dövizi değiştirilmeden önce ödeme geri alınmalıdır. Kapanmış işte hizmet değişmez; hareket geçmişi olan hizmet silinmez.
- **Planı kaydet / Kayıtlı planı yükle** tarih aralığına göre firma veritabanında kartları ve ayarları saklar. Sürüm kontrolü eşzamanlı düzenlemelerin birbirini ezmesini engeller. Sonradan atanmış veya uygunluğunu kaybetmiş işler yüklenen taslaktan ayıklanır. Test planı kaydedilemez; gerçek atama ayrıca yapılır.
- Plan önerisi önceki işin varışından sonraki işin alışına kuş uçuşu mesafeyi hesaplar; ortalama hız ve yol/yoğunluk katsayısı ile geçiş süresi tahmin eder. Uygun gruplardan en yakın olanı tercih eder. Mesafe, saat çakışması, grup sayısı, ara boşluk ve çalışma süresi dikkate alınır. Koordinatı eksik işler birleştirilmez. Bu hesap canlı trafik veya gerçek yol ağı sorgusu değildir.
- Transfer satışları ve şoför hakedişleri TRY/USD/EUR/GBP olarak girilebilir. Satış kuru kullanıcı tarafından kaydedilir, otomatik kur servisi yoktur. Eski finans/gelir raporlarındaki `price` ve `paid_amount` alanları TRY karşılığı olarak korunur; cari ekranı özgün dövizi gösterir. Tahsilatlı işin kuru ve para birimi değiştirilemez. Tamamlanmış işin hakediş dövizi değişmez.
- Tarifelere ve sabit fiyat kurallarına para birimi eklendi; dövizler birbiriyle karıştırılmaz. Tahsilat satış dövizinde alınır. Kuruş yuvarlaması için özgün döviz tahsilatı ayrıca saklanır; son tahsilatta TRY karşılığı kapanır. Cari/şoför ekstresinde para birimi filtresi bulunur.
- **Operasyon Excel, Karşılamacı Excel ve Günlük ödeme Excel** gerçek XLSX dosyaları üretir. Başlıklar biçimlendirilir, ilk satır sabitlenir, filtreler eklenir. Ödeme dosyası her para birimi için ayrı sayfa ve tüm dönemlerin güncel kalan borçlarını ayrı sayfada verir. Seçili tarih aralığı ödeme hareketlerine uygulanır. Yolcu metinleri Excel formülü olarak çalıştırılmaz. Ödeme çıktısı yöneticiye özeldir.

Kurulum: `backend/` altında `php artisan db:migrate-all --force`. Dört yerel firma migration'ları uygulandı.

Canlı ortama bağlı kalanlar: Mozio/APL'nin doğrulanmış servis sözleşmesi ve API erişimi; AirLabs anahtarıyla gerçek uçuş sorgusu; Expo/EAS, FCM/APNs, gerçek cihaz testleri ve mağaza yayını; hosting/domain/HTTPS ve üretim veritabanı/queue/scheduler kurulumu. Bunlar gerçekleştirilmiş gibi gösterilmez. Yerel demo yapılandırması üretim ayarlarıyla değiştirilmedi.

Doğrulama: 92 backend testinin tamamı geçti; son döviz ekstresi kontrolleri ayrıca çalıştırıldı. Planlama motorunun 3 JavaScript testi geçti. Operasyon, planlama, hizmet formu, muhasebe ve eski CRM ekranları gerçek Chrome'da kontrol edildi; JavaScript hatası yok. XLSX dosyaları bağımsız okuyucuyla açıldı ve sayfaları görüntülendi. Üretim hazırlık kontrolü yerel demo için başarısızdır; canlı HTTPS, ayrı veritabanı yetkileri, kuyruk, scheduler ve servis yapılandırmaları sağlanmadan canlıya geçilmez.

### 26 Kasım 2026 — Şoför iş geçmişi
- Web şoför ekranına Bugün / Yaklaşan / Geçmiş sekmeleri, tarih aralığı, hızlı dönemler, arama, durum filtresi, sayfalama ve iş detayları eklendi.
- Bugün ekranı önceki günden devam eden açık işleri de gösterir; geçmiş kayıtlar salt okunurdur.
- Yeni `GET /api/v1/driver/jobs` uç noktası oturumdaki şoföre ve firmaya kapsamlıdır; finansal alanlar gizlidir.
- Yerel mobil uygulamada yaklaşan/geçmiş liste ekranı, filtreler, detaylar ve yaklaşan işin gününü açma eklendi.
- Doğrulama: demo şoför hesabıyla tarayıcı kontrolü (390 ve 320 px), geçmişte durum aksiyonu bulunmaması; mobil 4 test, TypeScript kontrolü ve Android Expo export başarılı. Gerçek cihaz testi yapılmadı.
- Backend regresyonunda diğer 92 test geçti; yeni şoför testleri ayrıca doğrulandı. İlk çalıştırmada test URL'sindeki `/v1` eksikliği düzeltildi.

## 28 Kasım 2026 — Navira marka revizyonu
- Uygulamanın görünen adı Navira; kullanıcının sağladığı yatay SVG logosu web girişine, platform yönetimine, operasyon paneline ve tanıtım sitesine uygulandı. Artius Agency geliştirici bağlantısı korundu.
- Sağlanan ikon PWA, tarayıcı/Apple dokunmatik ikonları ve Expo uygulama ikonuna eklendi; PWA önbellek sürümü yükseltildi. Mobil giriş için SVG'nin PNG çıktısı kullanılır.
- Oturum anahtarları, Expo slug ve paket kimlikleri mevcut kurulumlarla uyumluluk için korundu; görünen uygulama adı Navira. Telefonda yeni ikon/ad için native paketin yeniden kurulması gerekir.
- Demo firma adı Navira Demo olarak güncellendi; diğer firma kayıtları korunur.
- Web logo yüklenmesi ve giriş/panel açılışı Chrome'da doğrulandı; TypeScript kontrolü ve Android Expo JS export başarılı. Mağaza yayını veya gerçek cihaz ikon testi yapılmadı.

## 30 Kasım 2026 — Şoför U-ETDS talebi
- Kullanıcı tercihi: servis erişimi yok; şoför yalnız operasyon ekibine talep iletir. Resmî gönderim yapılmaz.
- Web ve native günlük iş kartına U-ETDS durumu, referans ve bildirim talebi eklendi. Talep mevcut operasyon U-ETDS takip ekranında bekliyor olarak görünür; push veya WhatsApp mesajı göndermez.
- Sunucu yalnız oturumdaki şoförün kendi işine izin verir; tekrar talep mevcut bekleyen kaydı değiştirmez, bildirildi/gerekli değil kayıtları korunur. İptal, reddedilen ve yolcu gelmedi işlerinde talep açılamaz.
- Mobil web menüsündeki Genel bakış ve diğer sekmeler aynı boyut/hizalama kurallarına bağlandı.
- Şoför API testleri: 3 test / 34 assertion başarılı. Native TypeScript ve web JavaScript sözdizimi kontrolü başarılı.

### Şoför alt menüsü ve rota önizlemesi — 30 Kasım 2026
- Web ve native şoför arayüzünde İşler / U-ETDS alt menüsü eklendi. Günlük, yaklaşan ve geçmiş listeleri İşler bölümünde kalır.
- U-ETDS listesi kabul edilmiş ve sonraki aşamalardaki işleri sunucudan sayfalı getirir. Kabul bekleyen iş için talep sunucuda reddedilir; operasyon ekibine talep iletilir, resmî servis gönderimi değildir.
- İş kartlarında Google Maps alış–bırakış rota önizlemesi bağlantısı bulunur. Kabul öncesi çalışır; koordinat yoksa adres kullanır. Uygulama içinde gömülü harita veya trafik tahmini değildir.
- 3 şoför testi / 37 assertion başarılı; tarayıcıda alt sekme geçişi, filtre görünürlüğü ve iki uçlu rota bağlantısı doğrulandı.

## 3 Aralık 2026 — Karşılama görevlisi
- Firma yöneticisi Kullanıcılar ekranından Karşılama görevlisi rolünde hesap açar. Operatör/yönetici transfer detayındaki Karşılama görevlisi düğmesinden havalimanı geliş işi olduğunu onaylar, görevli, buluşma noktası ve özel not atar.
- Bu personel hesabı tedarikçi/karşılamacı cari hizmetinden ayrıdır. Görevli webde `/app/greeter.html`, native mobilde özel karşılama ekranına yönlenir.
- Yalnız atanan işin kodu, alış saati/havalimanı, uçuş numarası, misafir adı/telefonu/kişi sayısı, bagajı, buluşma noktası ve karşılama notu sunulur. Finans, bırakış adresi ve genel operasyon notları API yanıtına dahil edilmez.
- Misafir karşılandı işlemi ayrı zaman damgası kaydeder; şoför/transfer durumunu değiştirmez. Tekrarlı işlem aynı zamanı korur. Başka görevliye ait kayıt ve diğer tüm yönetim API'leri rol kapsamında engellenir.
- Uçuş numarası mevcut kayıttır; canlı uçuş verisi sağlayıcı erişimi gerektirir. Atamalar ekran yenilendiğinde görünür; dış bildirim gönderimi eklenmedi.
- Dört yerel firma migration'ı uygulandı. Karşılama yetki/kullanıcı oluşturma testi 20 assertion ile geçti. TypeScript ve Android Expo JS export başarılı; dar web ekranı örnek veriyle kontrol edildi. Gerçek cihaz testi yapılmadı.

### 3 Aralık — Karşılama girişi ve kullanıcı düzenleme düzeltmesi
- Karşılama rolü sunucudaki web/mobile istemci izin listesine eklendi. Aynı hesap telefon, tablet veya bilgisayar tarayıcısından giriş yapabilir; görev kapsamı genişletilmedi.
- Firma yöneticisinin kullanıcı listesine Düzenle düğmesi eklendi. Operasyon, şoför ve karşılama hesaplarının kullanıcı adı, ad soyad, telefon ve isteğe bağlı yeni şifresi düzenlenir. Boş şifre mevcut parolayı korur. Rol değişimi bu formda yapılmaz; yönetici hesap koruması sürer.
- Yeni kullanıcı oluşturma formu düzenleme sonrasında ilk ayarlarına döner.

### Karşılama kabul ve sonuç akışı — 3 Aralık 2026
- Bekliyor → Kabul edildi → Misafir karşılandı / Misafir gelmedi. Kabul edilmeden sonuç kaydı açılamaz; terminal durumlar değişmez. Tekrarlanan istek zaman damgasını değiştirmez.
- Web/tablet ve native kartlarda bekleyen normal, karşılanan yeşil, gelmeyen kırmızı görünür. Metin etiketi de vardır. Operasyon atama penceresinde durum gösterilir.
- Karşılama durumu transferin şoför durumundan ayrıdır. Başka görevliye yeniden atanan açık karşılamanın kabulü sıfırlanır; yeni görevli kabul eder.
- Eski greeted_at kayıtları greeted durumuna taşındı. Dört yerel firma migration'ı uygulandı; TypeScript kontrolü başarılı.

### 3 Aralık — Web giriş tasarımı
- Navira marka alanı ve açık renk giriş formu ile iki sütunlu masaüstü düzeni; telefonda tek sütun.
- Şifre göster/gizle, tarayıcı parola yöneticisi alanları, yüklenme bildirimi, hata alanı, hesap desteği açıklaması ve demo bilgilerini doldurma düğmesi eklendi.
- web/index.html, web/login.html ve backend/public/login.html eşitlendi. Giriş tasarımı bağımsız login.css dosyasındadır; operasyon ekranının stillerini etkilemez.
- Chrome 1440/768/390/320 px taşma kontrolü, şifre göster/gizle ve gerçek demo hesabıyla giriş başarılı.
