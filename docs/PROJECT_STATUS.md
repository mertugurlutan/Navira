# Navira — Proje Durumu ve Teknik Takip

> Son güncelleme: 2026-12-04  
> Repository: `mertugurlutan/Navira`  
> NAV-001 PR: [#1 — NAV-001](https://github.com/mertugurlutan/Navira/pull/1) (merged)  
> NAV-002 dalı: `fix/nav-002-integration-idempotency-scope`

Bu belge, GitHub üzerinde yapılan değişiklikleri, test doğrulamalarını ve açık işleri takip eder. NAV-001 `main` dalına merge edilmiştir. NAV-002 düzeltmesi ayrı çalışma dalında geliştirilmekte ve CI doğrulaması beklemektedir.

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

**NAV-001 uygulama, test ve entegrasyon aşamaları tamamlandı.** PR #1, başarılı CI run #28 sonrasında squash yöntemiyle `main` dalına merge edilmiştir.

### İleri test kapsamı iyileştirmesi

Atama ve pasifleştirme endpoint'lerine iki ayrı HTTP isteğinin gerçekten eşzamanlı gönderildiği uçtan uca yarış testi ayrıca eklenmedi. Mevcut MariaDB entegrasyon testi, iki DB bağlantısıyla gerçek satır kilidi/bloklama davranışını doğrular. Endpoint seviyesinde eşzamanlı HTTP testi, NAV-001'i engelleyen mevcut bir başarısızlık değil; sonraki test kapsamı iyileştirmesidir.

## NAV-002 — Entegrasyon idempotency kapsamı

**Durum: Hata doğrulandı; düzeltme branch'inde uygulanıyor, CI sonucu bekleniyor.**

### Bulgu

`integration_requests` tablosunda idempotency anahtarı tek başına benzersizdi. `IntegrationController` tekrar sorgusunu da yalnızca bu anahtarla yapıyordu. Aynı firma için üretilmiş iki farklı entegrasyon token'ı aynı dış rezervasyon kimliğini gönderdiğinde ikinci entegrasyon ilk entegrasyonun iş kaydını alabiliyordu.

### Uygulanan düzeltme (branch: `fix/nav-002-integration-idempotency-scope`)

1. Tenant migration'ına nullable `integration_api_token_id` alanı eklendi.
2. Benzersizlik `integration_api_token_id + idempotency_key` birleşimine taşındı.
3. İlk sorgu ve unique ihlali sonrası tekrar sorgusu token ID ile sınırlandırıldı.
4. Yeni idempotency kayıtlarına token ID yazılıyor.
5. Aynı anahtarı kullanan iki farklı token'ın ayrı iş oluşturduğunu ve her token'ın kendi tekrarında kendi işini aldığını doğrulayan feature testi eklendi.
6. Entegrasyon dokümantasyonu güncellendi.

### Eski kayıtlarla ilgili migration kararı

Önceki sürüm idempotency kaydının hangi token'a ait olduğunu saklamıyordu. Bu nedenle geçmiş satırların sahipliğini güvenilir biçimde geriye dönük belirlemek mümkün değil. Migration bu kayıtları silmez; yeni alanı `NULL` bırakır ve yeni kayıtları token ID ile ilişkilendirir. Böylece geçmiş veriler korunur, fakat eski kayıtlar yeni token bazlı tekrar kontrolüne katılmaz. Geçiş sonrasında eski bir dış rezervasyon kimliği yeniden gönderilirse yeni bir iş oluşabilir; bu, sahipliği bilinmeyen eski anahtarların yanlış entegrasyona ait iş kaydını döndürmesini önlemek için bilinçli bir uyumluluk tercihidir.

### Doğrulama

- [x] Farklı token'larda aynı anahtar senaryosu için test yazıldı
- [ ] SQLite feature testleri
- [ ] MariaDB feature testleri
- [ ] PR CI kontrolleri
- [ ] PR incelemesi ve merge

## Yayın öncesi / operasyonel işler

Proje henüz canlıya alınmadığı için aşağıdakiler NAV-001 kapsamı dışındadır:
- [ ] Alan adı seçimi (`navira.app` veya `navira.com`)
- [ ] Hosting, DNS ve SSL yapılandırması
- [ ] Canlı ortam API ve entegrasyon testleri
- [ ] Canlı veritabanı yedekleme, geri yükleme ve izleme kontrolleri

---

Bu belge teknik takip kaydıdır. Kodun tamamlanması, CI doğrulaması ve ana dala merge edilmesi birbirinden ayrı aşamalar olarak izlenir.
