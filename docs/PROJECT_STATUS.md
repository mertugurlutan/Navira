# Navira — Proje Durumu ve Teknik Takip

> Son güncelleme: 2026-12-04  
> Repository: `mertugurlutan/Navira`  
> İlgili çalışma: [NAV-001 Pull Request #1](https://github.com/mertugurlutan/Navira/pull/1)

Bu belge, GitHub üzerinde yapılan NAV-001 çalışmalarını, doğrulama sonuçlarını ve takipte kalan işleri kaydeder. Kod değişiklikleri `fix/nav-001-driver-assignment-race` dalındadır; `main` dalına henüz alınmamıştır.

## Genel durum

- **NAV-001 uygulaması:** Tamamlandı.
- **CI doğrulaması:** SQLite ve MariaDB test işleri başarılı.
- **Pull Request:** Açık; incelemeye hazır hale getirilecek.
- **Merge:** Henüz yapılmadı.

## NAV-001 — Şoför atama ve pasifleştirme yarış koşulu

### Problem

Şoföre iş atanması ile şoförün veya bağlı şirket kullanıcısının pasifleştirilmesi eşzamanlı gerçekleştiğinde işlemlerin birbiriyle çakışma riski vardı. Açık işi bulunan şoförün pasifleştirilmesi ve pasif şoföre yeni iş atanması engellenmelidir.

### Yapılan değişiklikler

1. Atama ve pasifleştirme akışlarında tutarlı satır kilidi sırası uygulandı: önce driver, sonra user.
2. Şoförün aktifliği ve açık işleri transaction içinde, kilitler alındıktan sonra yeniden kontrol ediliyor.
3. Her iki pasifleştirme yolunda da açık iş kontrolü transaction içine taşındı.
4. Pasifleştirme sırasında şoförün vardiya durumu `off_shift` yapılıyor ve `current_vehicle_id` temizleniyor.
5. Pasifleştirilen kullanıcının Sanctum tokenları iptal ediliyor.
6. İş atamasında şoförün aktif kullanıcıya bağlı olduğu ve seçilen aracın o şoföre ait ve aktif olduğu doğrulanıyor.
7. Açık iş koruması, pasif şoföre atama reddi, token iptali ve araç temizliği için feature testleri eklendi.
8. MariaDB'de ikinci bağlantının kilitli driver satırına erişiminin bekletildiğini doğrulayan veritabanı kilit testi eklendi.

### Etkilenen ana dosyalar

- `backend/app/Http/Controllers/Api/CompanyUserController.php`
- `backend/app/Http/Controllers/Api/DriverController.php`
- `backend/app/Http/Controllers/Api/JobController.php`
- `backend/tests/Feature/BusinessRulesPhaseTwoTest.php`

CI ve test uyumluluğu kapsamında ayrıca:

- `.github/workflows/backend-tests.yml`
- `backend/app/Support/LoginIpGuard.php`
- `backend/tests/Feature/AdminDatabaseTest.php`
- `backend/tests/Feature/OperationWorkspaceTest.php`
- `backend/phpunit.xml`

üzerinde değişiklik yapıldı.

### Test ve CI sonuçları

Son doğrulanmış commit: `3fc51e8ab476a54fad1ec74b0081566f4edad2c8`

| CI işi | Sonuç | Test özeti |
|---|---|---|
| Laravel feature tests (SQLite) | Başarılı | 102 geçti, 1 atlandı; 585 assertion |
| Laravel feature tests (MariaDB 11.4) | Başarılı | 103 geçti; 587 assertion |

SQLite ortamında atlanan tek test MariaDB/MySQL satır kilidi davranışına özel entegrasyon testidir; bu test MariaDB işinde çalışıp geçti.

Aynı commit için hem push hem pull request workflow çalışmaları başarılı tamamlandı:

- [Push workflow — run #23](https://github.com/mertugurlutan/Navira/actions/runs/47336134036)
- [Pull request workflow — run #24](https://github.com/mertugurlutan/Navira/actions/runs/47336143138)

Test komutları PHPUnit warning, deprecation ve notice ayrıntılarını gösterecek şekilde çalıştırıldı. Son SQLite çıktısında ayrıca bir PHPUnit warning/deprecation kaydı raporlanmadı.

## Kalan işler

### NAV-001 kapanış adımları

- [x] Uygulama değişiklikleri
- [x] SQLite feature testleri
- [x] MariaDB feature testleri
- [x] MariaDB satır kilidi testi
- [x] Push ve pull request CI kontrolleri
- [ ] Pull Request incelemesi ve onayı
- [ ] Pull Request'in `main` dalına merge edilmesi

Not: Ayrı iki HTTP isteğinin aynı anda atama ve pasifleştirme endpoint'lerine gönderildiği uçtan uca yarış testi mevcut test kapsamına ayrıca eklenmedi. Mevcut MariaDB testi gerçek veritabanı satır kilidini iki bağlantıyla doğrular; endpoint seviyesinde eşzamanlılık testi gelecekteki test kapsamı iyileştirmesi olarak tutulmalıdır.

### Sonraki teknik inceleme başlığı

**NAV-002 — Entegrasyon idempotency kapsamı (inceleme adayı)**

İlk kod incelemesinde idempotency anahtarının entegrasyon/istemci kapsamına göre ayrıştırılmaması ihtimali görüldü. Farklı entegrasyonların aynı `external_id` veya idempotency anahtarını kullanması durumunda kayıtların birbirine karışıp karışmadığı doğrulanmalı. Bu başlık henüz uygulanmış bir düzeltme veya doğrulanmış hata değildir; ayrı inceleme ve test gerektirir.

## Yayın öncesi / operasyonel işler

Proje canlıya alınmadığı için aşağıdaki işler NAV-001 kapsamı dışındadır ve yayın öncesi ayrıca tamamlanmalıdır:

- Ürün alan adı seçimi (`navira.app` veya `navira.com`).
- Hosting, DNS ve SSL yapılandırması.
- Canlı ortam API ve entegrasyon testleri.
- Canlı veritabanı yedekleme, geri yükleme ve izleme kontrolleri.

---

Bu belge teknik takip kaydıdır. Bir işin tamamlanmış sayılması için ilgili kodun yanı sıra test ve PR durumunun da doğrulanması gerekir.
