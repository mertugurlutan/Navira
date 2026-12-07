# Artius Transfer — yerel backend

Backend, Laravel 12 + Sanctum + `stancl/tenancy` ile `backend/` klasöründe kurulu. Her firmanın kullanıcı, araç, şoför, iş ve token tabloları kendi MariaDB veritabanında bulunur. Merkezi `artius_central` veritabanında yalnızca tenant kayıtları ve Laravel'in merkezi altyapı tabloları tutulur.

Proje dört parçaya ayrılmıştır: **ayrı tanıtım sitesi** `marketing-site/`, web uygulaması ve girişi `web/`, iOS/Android uygulaması `mobile/`, API ve yönetim komutları `backend/` klasöründedir. Tanıtım sitesi bağımsız hosta aktarılabilir; blog ve modül alt sayfaları `noindex` taslaktır ve ana menüye bağlı değildir. Web uygulamasının giriş sayfası `web/index.html` ve `/login.html` olarak kullanılabilir; giriş sonrası modüller `/app/` altındadır.

Yerel Laravel sunucusu tanıtım sitesini `backend/public/index.html`, `site.css`, `site-config.js`, `site.js` ve `assets` symlink'leriyle; uygulamayı `backend/public/app` ve `backend/public/login.html` üzerinden sunar. Ayrı tanıtım hostuna aktarırken yalnızca `marketing-site/` içeriğini yükle. Uygulama başka bir domainde olacağı için yayından önce `marketing-site/site-config.js` içindeki `ARTIUS_APP_URL` alanına gerçek uygulama giriş adresini yaz; bu adres henüz belirlenmedi. Web uygulamasının API adresi `web/app/config.js` içinde yapılandırılır. `web/`, `mobile/` ve `backend/` yayınları birbirinden ayrı tutulur.

## 1. XAMPP ve veritabanı

XAMPP MariaDB'yi başlat. XAMPP yönetim penceresinden MySQL'i başlatabilir veya terminalde `sudo /Applications/XAMPP/xamppfiles/xampp start` çalıştırabilirsin. Apache bu projeyi sunmak için gerekli değil; Laravel geliştirme sunucusu kullanılıyor.

phpMyAdmin'i açıp `artius_central` adında boş bir veritabanı oluştur. Karakter seti `utf8mb4` olsun. Yerel `.env` XAMPP varsayılanı olan `root` / boş parola ile bu DB'ye bağlanacak.

## 2. Merkezi tabloları oluştur

```bash
cd backend
/Applications/XAMPP/xamppfiles/bin/php artisan db:migrate-all
```

Bu komut merkezi `tenants` tablosunu oluşturur. Tenant tabloları `database/migrations/tenant/` altındadır ve yeni bir firma kaydında `TenantCreated` event pipeline'ı tarafından sırayla çalıştırılır: önce veritabanı oluşturulur, sonra migration yapılır. Pipeline senkron çalışacak şekilde ayarlı.

## 3. Demo firma (isteğe bağlı)

Yalnızca yerel geliştirme için iki demo firmayı, kullanıcıları ve şoför araçlarını oluşturur (`db:seed` de aynı işi yapar; production ortamında çalışmayı reddeder):

```bash
/Applications/XAMPP/xamppfiles/bin/php artisan db:seed
```

Demo kullanıcılarının parolası `DEMO_SEED_PASSWORD` ile sunucu/yerel `.env` dosyasında isteğe bağlı olarak belirlenir. Değer boş bırakılırsa her seed/kurulum işleminde kriptografik rastgele bir parola üretilir ve yalnızca komut çıktısında gösterilir. Üretimde `demo:install` için güçlü bir `DEMO_SEED_PASSWORD` zorunludur.

- `yonetici@akdeniz`, `yonetici@lara` (firma yöneticisi)
- `operasyon@akdeniz`, `operasyon@lara` (operasyon)
- `emre@akdeniz`, `selim@akdeniz`, `can@lara` (şoför)

Bu hesapları canlı ortamda kullanma.

### Firma personeli için iki aşamalı doğrulama

Firma yöneticileri (`company_admin`) ve operatörler (`operator`) web ve mobil girişte parola sonrasında authenticator kodu veya tek kullanımlık kurtarma kodu girmelidir. Platform yöneticilerinin mevcut TOTP akışı ayrıdır. Şoför ve karşılama hesapları bu zorunluluğun dışındadır.

Yeni migration'ları tüm tenant veritabanlarına uyguladıktan sonra her yönetici/operatör için komutu ayrı ayrı çalıştır:

```bash
cd backend
php artisan db:migrate-all --force
php artisan tenant:2fa:setup akdeniz yonetici
php artisan tenant:2fa:setup akdeniz operasyon
php artisan tenant:2fa:setup lara yonetici
php artisan tenant:2fa:setup lara operasyon
```

Demo tenant kullanılıyorsa `demo` ve `operasyon` hesapları için firma kodu `demo` kullanılır. Komut authenticator kodunu doğrulamadan 2FA'yı etkinleştirmez; kurtarma kodlarını yalnızca bir kez gösterir. Ayrıntı: [TOTP enrollment ve reset](docs/TOTP_ENROLLMENT.md).

## 4. Gerçek firma oluştur

Yetkili sistem yöneticisi yeni firma için şu komutu çalıştırır. İlk yönetici parolası terminalde gizli istenir:

```bash
/Applications/XAMPP/xamppfiles/bin/php artisan tenants:onboard acme "Acme Transfer" admin "Firma Yöneticisi" --max-drivers=20 --timezone=Europe/Istanbul
```

Komut ayrı tenant DB'sini ve tablolarını kurar, `company_admin` hesabını ekler. Kullanıcı `admin@acme` ile giriş yapar. DB isimleri `config/tenancy.php` içindeki `database.prefix` ayarına göre oluşur (`tenantacme`). XAMPP MySQL kullanıcısının tenant DB'lerini oluşturma yetkisi olmalı.

Bir tenant kapatılırken merkezi kaydı silmek o firmanın DB'sini de `TenantDeleted` pipeline'ıyla siler. Bu işlem geri alınamaz; önce yedek al.

## 5. Uygulamayı aç

```bash
cd backend
/Applications/XAMPP/xamppfiles/bin/php artisan serve --host=127.0.0.1 --port=8000
```

Tarayıcıda `http://127.0.0.1:8000/` adresini aç. Sağlık kontrolü `http://127.0.0.1:8000/up`, API girişi `http://127.0.0.1:8000/api/v1/auth/login`.

## Testler

```bash
cd backend
/Applications/XAMPP/xamppfiles/bin/php artisan test
```

Testler MariaDB'ye dokunmaz: merkezi DB bellekte SQLite, her test için geçici bir tenant SQLite dosyası açılıp silinir (`tests/TenantTestCase.php`). Çalışan bir sunucuya karşı uçtan uca kontrol için `python3 scripts/smoke_test.py http://127.0.0.1:8000` (önce demo verisi yüklenmeli).

## Zamanlayıcı (scheduler)

Periyodik işler Laravel zamanlayıcısıyla çalışır: şoför yola çıkış hatırlatması (her dakika), süresi dolmuş oturum anahtarlarının silinmesi (`tokens:prune-expired`, her gün), KVKK anonimleştirmesi (`privacy:anonymize`, her gün) ve readiness kontrolü için bir heartbeat. Sunucuda uygulama kullanıcısının crontab'ına (`crontab -e`) şu satır eklenir:

```cron
* * * * * cd /srv/artius/backend && php artisan schedule:run >> /dev/null 2>&1
```

Yerelde aynı işi ayrı bir terminalde `/Applications/XAMPP/xamppfiles/bin/php artisan schedule:work` yapar. Planlanan görevler: `/Applications/XAMPP/xamppfiles/bin/php artisan schedule:list`.

## Kuyruk

Bildirim gönderimi gibi dış servis çağrıları kuyruğa alınır; API isteği Expo'yu beklemez. Üretimde `QUEUE_CONNECTION=database`. Kuyruk kayıtları her zaman **merkezi** DB'deki `queue_jobs` tablosuna yazılır (firma DB'lerindeki `jobs` tablosu transfer işleridir, karıştırılmamalı). İşçi `deploy/artius-queue.service` systemd birimiyle sürekli çalışır. Yerelde `.env` içinde `QUEUE_CONNECTION=sync` kalabilir; işler anında çalışır.

## Dağıtım (deploy)

Her kod güncellemesinden sonra sunucuda `scripts/deploy.sh` çalıştırılır (`PHP=/Applications/XAMPP/xamppfiles/bin/php scripts/deploy.sh` ile PHP yolu verilebilir). Betik uygulamayı bakım moduna alır, merkezi **ve tüm firma** migration'larını admin DB hesabıyla çalıştırır (`db:migrate-all`), config/route önbelleğini yeniler, kuyruk işçilerini yeniden başlatır ve `app:production-readiness` kontrolünü yapar. Firma migration'ları atlanırsa yeni sütunları kullanan istekler `Unknown column` hatasıyla düşer (12 Kasım loglarındaki `route_distance_km` hatası bu yüzdendi).

## Veritabanı hesapları

Üretimde üç ayrı MariaDB hesabı kullanılır; `deploy/db-users.sql` parolalar değiştirilip root ile bir kez çalıştırılır:

- `artius_app` (`DB_USERNAME`): API'nin günlük bağlantısı; yalnızca veri okur/yazar, tablo ya da veritabanı oluşturamaz/silemez.
- `artius_admin` (`DB_ADMIN_CONNECTION=mysql_admin`, `DB_ADMIN_USERNAME`): migration, yeni firma DB'si açma ve firma silme. Uygulama bu hesabı yalnız bu işlemler sırasında kullanır.
- `artius_backup`: yalnız okuma; `scripts/backup.sh` için.

Migration'lar `php artisan db:migrate-all --force` ile (merkezi + tüm firmalar, admin hesabıyla) çalıştırılır; `scripts/deploy.sh` bunu yapar.

## Yedekleme ve geri yükleme

- `scripts/backup.sh`: merkezi DB, tüm `tenant*` DB'leri ve `backend/storage/app` (araç gideri fişleri) için sıkıştırılmış, SHA-256 doğrulamalı bir yedek seti oluşturur; `RETENTION_DAYS` (varsayılan 14) günden eski setleri siler. Başarılı her çalışmada `BACKUP_DIR/last_success` yazılır; `.env` içindeki `BACKUP_LAST_SUCCESS_FILE` bu dosyayı gösterirse readiness kontrolü yedeğin 26 saatten eski olmadığını doğrular. Uzak depo henüz seçilmedi; seçildiğinde `BACKUP_POST_HOOK` ile set dışarı kopyalanır.
- `scripts/restore-test.sh`: son seti geçici `restoretest_*` DB'lerine yükler, tablo sayılarını canlıyla karşılaştırır ve siler. Haftada bir çalıştırılmalı.
- `scripts/restore.sh <set> <db>`: tek bir DB'yi yedekten geri yükler (onay ister; önce `php artisan down`).

```cron
30 2 * * *  MYSQL_DEFAULTS_FILE=/etc/artius/backup.cnf BACKUP_DIR=/var/backups/artius /srv/artius/scripts/backup.sh
0  4 * * 0  MYSQL_DEFAULTS_FILE=/etc/artius/admin.cnf  BACKUP_DIR=/var/backups/artius /srv/artius/scripts/restore-test.sh
```

`/etc/artius/*.cnf` dosyaları `[client]` altında `user=` ve `password=` içerir, izni `600` olur. Yerel XAMPP'ta: `MYSQL=/Applications/XAMPP/xamppfiles/bin/mysql MYSQLDUMP=/Applications/XAMPP/xamppfiles/bin/mysqldump MYSQL_USER=root BACKUP_DIR=~/artius-backups scripts/backup.sh`.

## Güvenlik kuralları

- **Şifre değişikliği:** kullanıcı kendi şifresini `PUT /api/v1/me/password` ile değiştirir (mevcut şifre gerekir); diğer cihazlardaki oturumları kapanır. Yönetici/operasyon bir kullanıcının şifresini sıfırlarsa o kullanıcının tüm oturumları kapanır.
- **İki aşamalı doğrulama:** firma yöneticileri ve operatörler hem web hem mobil girişte TOTP veya tek kullanımlık kurtarma kodu kullanır. Şoför/karşılama rolleri bu zorunluluğun dışındadır; platform yöneticileri merkezi TOTP akışını kullanır. Enrollment/reset: `php artisan tenant:2fa:setup <firma-kodu> <kullanıcı-adı>`.
- **IP kısıtı:** web'den giren operasyon ve firma yöneticisi hesapları en fazla 2 farklı IP adresinden kullanılabilir; ilk iki adres otomatik kaydedilir. Firma yöneticisi `DELETE /api/v1/company/users/{id}/login-ips` ile sıfırlar; kilitlenen firma yöneticisini platform yöneticisi açar. Mobil girişte IP bağlama uygulanmaz; ancak firma yöneticisi ve operatörler için TOTP zorunludur. Şoförler mevcut IP kısıtından muaftır. Eski iki-IP koruması TOTP gerçek personel hesaplarında canlıya alınıp doğrulanana kadar tutulur. Sunucu proxy/yük dengeleyici arkasındaysa `TRUSTED_PROXIES` ayarlanmalıdır.
- **Kullanıcı adları:** küçük harf, rakam, `.`, `_`, `-`; harf/rakamla başlar. `@` ve boşluk içeremez.
- **CSP:** sayfalarda inline script/stil yoktur. Laravel yanıtları `Content-Security-Policy` başlığını taşır; statik dosyalar için web sunucusuna `deploy/nginx-security-headers.conf` eklenir.

## KVKK

- Firma yöneticisi `PUT /api/v1/company/settings` ile kişisel veri saklama süresini (ay) belirler; platform yöneticisi de değiştirebilir. Süre dolan tamamlanmış/iptal/no-show işlerde yolcu adı, telefonu, uçuş no ve notlar her gece anonimleştirilir; tutar ve tarih gibi mali veriler kalır. Süre tanımlı değilse hiçbir şey silinmez ve readiness kontrolü uyarır.
- Kişisel veri içeren dışa aktarmalar (ör. e-posta raporu) firma DB'sindeki `personal_data_access_logs` tablosuna kim/ne zaman/hangi IP ile kaydedilir.
- `gizlilik.html` aydınlatma metni **taslaktır**; `[DOLDURULACAK]` alanları veri sorumlusu ve hukuk danışmanı tarafından tamamlanmalıdır.

## Yapı ve ayarlar

- Merkezi migration: `backend/database/migrations/`
- Firma migration'ları: `backend/database/migrations/tenant/`
- API rotaları: `backend/routes/api.php`
- Tenant açma komutu: `backend/app/Console/Commands/CreateTenantCommand.php`
- Tenant oluşturma/silme ve DB geçiş event'leri: `backend/app/Providers/TenancyServiceProvider.php`
- DB bağlantısı: `backend/.env`; canlı ortama taşırken `APP_DEBUG=false`, güçlü DB kimlik bilgileri ve ayrı DB yetkili kullanıcı ayarla.

Bu XAMPP kurulumu yalnızca yerel geliştirme içindir. Proje henüz canlı sunucuya dağıtılmadı.

## Mobil uygulama (Android ve iOS)

`mobile/` tek Expo / React Native uygulamasıdır; aynı kaynak kod iki platformda derlenir. Firma yöneticisi ve operasyon personeli tarih seçerek işleri görüntüler, transfer oluşturur/düzenler, şoför ve araç kayıtlarını yönetir, şoför atar ve işi iptal eder. Yalnız firma yöneticisi günlük rapor ve ayrı gelir/gider alanını görür; bu alanda transfer geliri, Google Routes tahmini mesafesi, yakıt tüketimi/fiyatı ve diğer giderler tutulur. Yöneticiler operasyon ve şoför kullanıcılarını açıp devre dışı bırakabilir. Şoför kendisine atanmış işleri görür, alış/bırakış noktalarını haritada açar ve yalnızca iş durumunu günceller. Transfer bilgilerini API tarafında yalnızca operasyon personeli ve firma yöneticisi değiştirebilir; şoför kabul ettikten sonra iş kilitlenir. Firma başına etkin kullanıcı terminal kotası tüm rolleri sayar; ayrıca etkin şoför kotası uygulanır. API oturumu cihazın güvenli anahtar deposunda tutulur. Uygulama hiçbir veritabanı adresi, kullanıcı adı veya parolası taşımaz.

Yerel geliştirme:

```bash
cd mobile
cp .env.example .env
# .env içindeki IP'yi bu bilgisayarın yerel ağ IP'siyle değiştir.
npm install
npx expo start
```

Expo'dan önce ikinci bir terminalde backend'i yerel ağa aç:

```bash
cd backend
/Applications/XAMPP/xamppfiles/bin/php artisan serve --host=0.0.0.0 --port=8000
```

Fiziksel telefon `localhost` adresini bilgisayar olarak görmez. `.env` içindeki adres bilgisayarın yerel ağ IP'si olmalı, telefon ve bilgisayar aynı ağda bulunmalı; modemden port yönlendirmesi yapma. Telefonda Expo Go ile QR kodu açılabilir; gerçek anlık bildirimler için Expo projesi kimliği, Android FCM ve iOS APNs kimlik bilgileri ile development build gerekir. Bunun için mağazaya yayın yapmak gerekmez; bu kimlik bilgileri henüz tanımlı değilse bildirim teslimi kurulmuş sayılmaz.


### Firma ve platform yöneticisi

- `/app/platform.html` yalnızca Artius platform yöneticilerine ait giriş alanıdır; müşteri firma oturumlarından ayrıdır. İlk platform yöneticisini central veritabanında `cd backend && /Applications/XAMPP/xamppfiles/bin/php artisan migrate` sonrasında `/Applications/XAMPP/xamppfiles/bin/php artisan platform:admin kullaniciadi "Ad Soyad"` ile oluştur; parola terminalde gizli sorulur.
- Mevcut platform yöneticisi şifresini unuttuysa `cd backend && /Applications/XAMPP/xamppfiles/bin/php artisan platform:password-reset kullaniciadi` çalıştır. Yeni parola terminalde gizli istenir; tüm eski platform oturumları kapatılır.
- Platform yöneticisi bu ekrandan firma ve ilk firma yöneticisini oluşturur, firma durumunu ve kullanıcı/şoför limitlerini değiştirir. Her müşteri kendi tenant veritabanında kalır. Firma kullanıcı kotası firma yöneticisini de kapsar.
- Google Maps üzerinden sürüş mesafesi Google Routes API ile alınır. `GOOGLE_ROUTES_API_KEY` yalnız backend `.env` dosyasına konur; Routes API ve billing etkin olmalıdır. İstekler kullanıma göre ücretlendirilebilir; Google Cloud kota sınırı koy. Anahtar yoksa mesafe manuel girilebilir.
- Yeni finans alanı ve kullanıcı kotası tenant migration'larıyla açılır: `cd backend && /Applications/XAMPP/xamppfiles/bin/php artisan tenants:migrate`.

### Canlı sistem mimarisi ve güvenlik

- XAMPP geliştirme içindir; internete açık üretim sunucusu değildir. Üretimde HTTPS sertifikalı bir Linux sunucuda Laravel API çalışır. Mobil uygulamalar bu API'ye bağlanır.
- MariaDB yalnızca sunucu tarafında kalır. `artius_central` firma kayıtlarını; `tenant<kısa-kod>` veritabanları firmaların kullanıcı, araç, şoför, iş ve oturum verilerini tutar. Telefon uygulaması veritabanına doğrudan bağlanamaz.
- Veritabanı portu internete açılmaz; yalnızca uygulama sunucusu erişir. Günlük yedekler uygulama sunucusundan ayrı bir depoda tutulur ve geri yükleme düzenli olarak denenir.
- Üretimde bu dosyadaki XAMPP/root ayarları kullanılmaz. Sunucuda `backend/.env.production.example` örnek alınarak gerçek `.env` oluşturulur; `APP_DEBUG=false`, benzersiz `APP_KEY`, güçlü veritabanı parolaları ve `APP_URL=https://...` ayarlanır. Gerçek `.env` yedek depolarına veya kaynak koduna eklenmez.
- Yayından önce ve her deploy sonrasında `cd backend && php artisan app:production-readiness` çalıştırılır. Uygulama ayarlarını, DB hesap yetkilerini, bekleyen merkezi/firma migration'larını, kuyruğu, zamanlayıcının çalıştığını, yedeğin tazeliğini, CSP'yi ve KVKK saklama süresini denetler. FAIL satırı varsa yayına çıkılmaz. Güvenlik duvarı, TLS sonlandırması ve yedeklerin uzak kopyası sunucu tarafında ayrıca kontrol edilir.
- API tokenları 30 gün sonra geçersiz olur. Mobil uygulama tokenı iOS Keychain / Android Keystore üzerinden Expo SecureStore ile saklar. Üretim derlemesi HTTPS olmayan API adresini reddeder.
- Web ve mobil adres araması doğrudan Google'a gitmez; Laravel API sunucu tarafındaki `GOOGLE_PLACES_API_KEY` ile istekleri proxy'ler. Genel adres araması için Google Cloud Places API (New) anahtarı `backend/.env` içine konur; anahtar uygulama dosyalarına eklenmez. Places istekleri kullanıma göre ücretlendirilebilir; anahtarı etkinleştirmeden önce API kısıtlaması, kota ve bütçe uyarısı ayarla. Anahtar eklenene kadar Antalya'daki kayıtlı demo noktaları seçilebilir.
- Yeni firma açma/silme işlemi veritabanı oluşturma/silme yetkisi gerektirir; bu yetki yalnız `artius_admin` hesabındadır (bkz. "Veritabanı hesapları"). API'nin günlük hesabı veritabanı veya tablo silemez.
- Üretim sunucusu, alan adı, TLS ve yedekleme sağlayıcısı henüz seçilmedi. Bu nedenle üretim veritabanını açma ve gerçek firma verisini taşıma adımı beklemede; sağlayıcı belirlendiğinde `artius_central` ve firma DB'leri sunucuda oluşturulup migration ile kurulacak.

Mobil EAS, Android/iOS kimlik bilgileri ve release adımları [mobil yayın kontrol listesinde](mobile/RELEASE_CHECKLIST.md) açıklanmıştır. Ayrı web, mobil ve backend paketlerinin yapısı [yayın paketleri notunda](YAYIN_PAKETLERI.md), üretim sunucusu, DNS/TLS, uzak yedek deposu ve devreye alma adımları [üretim kontrol listesinde](deploy/PRODUCTION_CHECKLIST.md); dış iş API'si sözleşmesi [entegrasyon notlarında](backend/INTEGRATIONS.md) yer alır. Bu hesaplar ve sağlayıcılar bağlanmadan gerçek mağaza paketi veya canlı deploy yapılmaz.
