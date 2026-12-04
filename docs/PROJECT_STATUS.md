# Navira — Proje Durumu ve Teknik Takip

> Son güncelleme: 2026-12-04  
> Repository: `mertugurlutan/Navira`  
> NAV-001 dalı: `fix/nav-001-driver-assignment-race`  
> İlgili PR: [#1 — NAV-001](https://github.com/mertugurlutan/Navira/pull/1)

Bu belge, GitHub üzerinde yapılan değişiklikleri, test doğrulamalarını ve açık işleri takip eder. NAV-001 değişiklikleri ayrı çalışma dalındadır; `main` dalına henüz merge edilmemiştir.

## Genel durum

| Başlık | Durum |
|---|---|
| NAV-001 kod düzeltmeleri | Tamamlandı |
| SQLite CI | Başarılı |
| MariaDB 11.4 CI | Başarılı |
| Gerçek MariaDB satır kilidi testi | Başarılı |
| PR #1 | Açık, inceleme/merge bekliyor |
| NAV-002 | İnceleme bekliyor |

## NAV-001 — Şoför atama ve pasifleştirme yarış koşulu

### Problem

Şoföre iş atanması ile şoförün veya bağlı şirket kullanıcısının pasifleştirilmesi eşzamanlı gerçekleştiğinde işlemler çakışabilirdi. Açık işi bulunan şoförün pasifleştirilmesi ve pasif şoföre yeni iş atanması engellenmelidir.

### Yapılan uygulama değişiklikleri

1. Atama ve pasifleştirme akışlarında tutarlı satır kilidi sırası uygulandı: önce driver, sonra user.
2. Şoförün ve bağlı kullanıcının aktifliği, kilitler alındıktan sonra transaction içinde yeniden kontrol ediliyor.
3. Her iki pasifleştirme endpoint'inde açık iş kontrolü transaction içine taşındı.
4. Pasifleştirme sırasında şoförün vardiya durumu `off_shift` yapılıyor ve `current_vehicle_id` temizleniyor.
5. Pasifleştirilen kullanıcının Sanctum tokenları iptal ediliyor.
6. İş atamasında şoförün aktif kullanıcıya bağlı olduğu, seçilen aracın o şoföre ait ve aktif olduğu doğrulanıyor.
7. Açık iş koruması, pasif şoföre atama reddi, token iptali ve araç temizliği için feature testleri eklendi.
8. MariaDB'de iki ayrı bağlantıyla gerçek satır kilidi davranışını doğrulayan entegrasyon testi eklendi.

### Etkilenen dosyalar

Uygulama ve testler:
- `backend/app/Http/Controllers/Api/CompanyUserController.php`
- `backend/app/Http/Controllers/Api/DriverController.php`
- `backend/app/Http/Controllers/Api/JobController.php`
- `backend/tests/Feature/BusinessRulesPhaseTwoTest.php`

CI ve veritabanı uyumluluğu:
- `.github/workflows/backend-tests.yml`
- `backend/phpunit.xml`
- `backend/app/Support/LoginIpGuard.php`
- `backend/tests/Feature/AdminDatabaseTest.php`
- `backend/tests/Feature/OperationWorkspaceTest.php`

### Test doğrulaması

Kod doğrulamasında raporlanan test özeti:

| CI işi | Sonuç | Test özeti |
|---|---|---|
| Laravel feature tests (SQLite) | Başarılı | 102 geçti, 1 atlandı; 585 assertion |
| Laravel feature tests (MariaDB 11.4) | Başarılı | 103 geçti; 587 assertion |

SQLite ortamında atlanan tek test MariaDB/MySQL satır kilidi davranışına özel entegrasyon testidir. Aynı test MariaDB işinde çalıştırılıp geçti.

En son dal commit'i: `b364919aa2a69667f9055874b4f805d44d54f9b0`

Bu commit üzerinde hem push hem pull request workflow'larının iki işi de başarıyla tamamlandı:
- [Push workflow run #26](https://github.com/mertugurlutan/Navira/actions/runs/47337077931)
- [Pull request workflow run #27](https://github.com/mertugurlutan/Navira/actions/runs/47337086755)

Her iki çalıştırmada da SQLite ve MariaDB job'ları `success` sonucuyla tamamlandı. Önceki kod doğrulama çalıştırmalarının test adetleri yukarıdaki tabloda verilmiştir.

### NAV-001 kapanış kontrol listesi

- [x] Uygulama değişiklikleri
- [x] Şoför ve kullanıcı satır kilitleri için tutarlı kilit sırası
- [x] Pasifleştirme öncesi açık iş kontrolü
- [x] Token iptali ve araç ilişkisinin temizlenmesi
- [x] Pasif şoföre atama engeli
- [x] SQLite feature testleri
- [x] MariaDB feature testleri
- [x] MariaDB gerçek satır kilidi testi
- [x] Push ve pull request CI kontrolleri
- [ ] PR #1'in son kod incelemesi ve onayı
- [ ] PR #1'in `main` dalına merge edilmesi

**NAV-001 uygulama ve test doğrulaması tamamlandı.** GitHub PR henüz açık olduğu için değişikliklerin `main` dalına entegrasyonu tamamlanmış değildir.

### İleri test kapsamı iyileştirmesi

Atama ve pasifleştirme endpoint'lerine iki ayrı HTTP isteğinin gerçekten eşzamanlı gönderildiği uçtan uca yarış testi ayrıca eklenmedi. Mevcut MariaDB entegrasyon testi, iki DB bağlantısıyla gerçek satır kilidi/bloklama davranışını doğrular. Endpoint seviyesinde eşzamanlı HTTP testi, NAV-001'i engelleyen mevcut bir başarısızlık değil; sonraki test kapsamı iyileştirmesidir.

## NAV-002 — Entegrasyon idempotency kapsamı

**Durum: İnceleme bekliyor; henüz doğrulanmış hata veya uygulanmış düzeltme değil.**

İlk statik incelemede idempotency anahtarının entegrasyon/istemci kapsamına göre ayrıştırılmaması ihtimali görüldü. Farklı entegrasyonların aynı `external_id` veya idempotency anahtarını kullanması halinde kayıtların birbirine karışıp karışmadığı kontrol edilmeli.

Sonraki adımlar:
- [ ] `IntegrationController` ve idempotency kayıt modelini incelemek
- [ ] Benzersizlik kısıtının tenant ve entegrasyon kapsamını doğrulamak
- [ ] Farklı entegrasyonların aynı dış kimliği kullanması senaryosunu test etmek
- [ ] Gerekirse migration, uygulama kodu ve test düzeltmesini hazırlamak

## Yayın öncesi / operasyonel işler

Proje henüz canlıya alınmadığı için aşağıdakiler NAV-001 kapsamı dışındadır:
- [ ] Alan adı seçimi (`navira.app` veya `navira.com`)
- [ ] Hosting, DNS ve SSL yapılandırması
- [ ] Canlı ortam API ve entegrasyon testleri
- [ ] Canlı veritabanı yedekleme, geri yükleme ve izleme kontrolleri

---

Bu belge teknik takip kaydıdır. Kodun tamamlanması, CI doğrulaması ve ana dala merge edilmesi birbirinden ayrı aşamalar olarak izlenir.
