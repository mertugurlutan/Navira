# Navira — Proje Durumu ve Teknik Takip

> Son güncelleme: 2026-12-07  
> Repository: `mertugurlutan/Navira`  
> NAV-001 PR: [#1 — NAV-001](https://github.com/mertugurlutan/Navira/pull/1) (merged)  
> NAV-002 PR: [#2 — NAV-002](https://github.com/mertugurlutan/Navira/pull/2) (merged)  
> NAV-003 PR: [#3 — NAV-003](https://github.com/mertugurlutan/Navira/pull/3) (merged)  
> NAV-004 PR: [#5 — NAV-004](https://github.com/mertugurlutan/Navira/pull/5) (merged)  
> NAV-005 PR: [#6 — NAV-005](https://github.com/mertugurlutan/Navira/pull/6) (merged)

Bu belge GitHub üzerinde yapılan değişiklikleri, test doğrulamalarını ve açık işleri takip eder. NAV-001–NAV-005 düzeltmeleri `main` dalına merge edilmiştir.

## 2026-12-07 — Teknik ve KVKK çalışma paketi kapanış değerlendirmesi

PR #73 (KVKK belge saklama matrisi taslağı), PR #74 (firma yöneticisi/operatör TOTP güvenliği) ve PR #75 (güncel durum, kurulum ve üretim öncesi dokümantasyon) ana dala alınmıştır. PR #75'in SQLite, MariaDB, mobil, Expo export, Gitleaks, backup hook ve restore cleanup kontrollerinin tamamı başarılıdır.

**Kod ve test kapsamındaki teknik işler tamamlandı:** hassas veri şifreleme, erişim denetimi ve route-inventory guard, kapalı transfer verisi anonimleştirme, CRM belge sınıflandırma/legal hold, salt-okunur saklama raporları, imha kayıtlarının sınıflandırılması, şifreli yedek/restore kontrolleri ve personel TOTP güvenliği uygulanmıştır.

**KVKK sınırı:** Bu depo teknik kontrolleri ve karar vermeyi destekleyen envanter/matris taslağını sağlar; Navira müşterilerinin veri sorumlusu sıfatı, işleme şartları ve belge bazlı nihai saklama süreleri hukuk/İK/muhasebe tarafından onaylanmalıdır. Bu onay olmadan CRM belge otomatik silme ve genel erişim logu prune kapalı kalır. İmha işlem kayıtları için en az 3 yıllık koruma sınıfı uygulanır. Operasyonel transfer verisindeki 12 ay, genel kanuni süre değil ürün varsayılanıdır.

**Canlı ortam dışında kalan işler:** GitHub deposunun Private yapılması depo sahibi ayarı gerektirir; üretim DB/TDE ve gerçek anahtar/uzak yedek, domain/SSL, TOTP'nin gerçek personelle doğrulanması, iki-IP kısıtının sonradan kaldırılması ve imzalı mobil mağaza yayınları gerçek ortam/hesap gerektirir. Bunlar kod tamamlanma durumu ile karıştırılmamalıdır.

## 2026-12-06 — Güvenlik ve KVKK çalışmaları

| İş | Durum |
|---|---|
| CRM belge listeleme/indirme/silme erişim kayıtları (PR #35) | Ana dala alındı; tüm kontroller başarılı |
| CRM hassas alanlarının alan bazlı şifrelenmesi ve mevcut kayıt dönüşümü (PR #36) | Ana dala alındı; SQLite/MariaDB ve tüm kontroller başarılı |
| Kullanıcı telefonu ve legacy şoför ehliyet numarasının şifrelenmesi (PR #40) | Ana dala alındı; SQLite/MariaDB ve tüm kontroller başarılı |
| Restore-test SQL tanımlayıcı kaçış hatası (PR #39) | Ana dala alındı; SQLite/MariaDB ve tüm kontroller başarılı |
| Cari liste ve araç profili görüntüleme erişim kayıtları (PR #37) | Ana dala alındı; tüm kontroller başarılı |
| KVKK veri envanteri ve saklama/imha değerlendirmesi (PR #38) | Ana dala alındı; teknik taslak, veri sorumlusu onayı bekliyor |

PR #36 ile CRM cari/şoför/araç profillerindeki hassas alanlar Laravel Crypt ile şifrelenir. PR #40 ayrıca `users.phone` ve legacy `drivers.license_no` alanlarını şifreler; mevcut düz metin değerleri tenant migration ile dönüştürülür. `users.name` ve `users.username` mevcut ekran/sıralama ve kimlik doğrulama gereksinimleri nedeniyle şimdilik şifrelenmez. APP_KEY güvenli saklanmalı ve anahtar rotasyonu planlı yapılmalıdır. Veritabanı disk/TDE ve yedek şifrelemesi canlı altyapıda ayrıca doğrulanmalıdır.

CRM belge son kullanma tarihi yalnızca uyarı üretir; otomatik silme yapmaz. `personal_data_access_logs` için de otomatik prune görevi yoktur: imha/anonimleştirme işlem kayıtları en az 3 yıl korunmalı, diğer erişim logları için ayrı amaç ve süre kararı verilmelidir. Belge türlerine göre hukuki saklama süreleri belirlenmeden otomatik silme açılmayacaktır. Operasyonel transfer verisi için mevcut 12 aylık varsayılan, genel kanuni süre değil ürün politikasıdır; muhasebe ve ticari kayıtlar ayrı sınıflandırılmalıdır.

## 2026-12-06 — PR #40 tamamlandı

- `users.phone` ve legacy `drivers.license_no` Laravel encrypted cast ile şifrelenir.
- Sütunlar şifreli metin boyutunu karşılamak üzere `TEXT` olarak genişletildi.
- Tenant migration mevcut düz metin değerlerini gruplar halinde şifreler; tekrar çalıştırmada şifreli değerleri korur.
- Testler hem şifreli-at-rest durumu hem model üzerinden şeffaf okuma hem de eski düz metin verinin backfill edilmesini doğrular.
- SQLite: 136 geçti, 1 atlandı; 887 assertion. MariaDB, mobil, Gitleaks, backup ve restore kontrolleri başarılı.
- [PR #40](https://github.com/mertugurlutan/Navira/pull/40)

## Genel durum

| Başlık | Durum |
|---|---|
| NAV-001 — Şoför atama/pasifleştirme yarışı | Tamamlandı, PR #1 merged |
| NAV-002 — Entegrasyon idempotency kapsamı | Tamamlandı, PR #2 merged |
| NAV-003 — İş geçmişinde kişisel veri anonimleştirme | Tamamlandı, PR #3 merged |
| NAV-004 — Uzak yedekleme başarı işaretçisi | Tamamlandı, PR #5 merged |
| NAV-005 — Restore test geçici veritabanı temizliği | Tamamlandı, PR #6 merged |
| SQLite ve MariaDB CI altyapısı | Aktif; NAV-005 CI kontrolleri başarılı |

## NAV-001 — Şoför atama ve pasifleştirme yarış koşulu

**Durum: Tamamlandı; PR #1 squash merge edildi.**

Atama ve pasifleştirme akışlarında tutarlı satır kilidi sırası uygulandı: önce driver, sonra user. Açık iş kontrolü transaction içine taşındı; pasifleştirme sırasında token'lar iptal edildi, sürücü vardiyası `off_shift` yapıldı ve araç ilişkisi temizlendi. Atama akışı sürücünün ve aracın uygunluğunu kilit altında tekrar doğrular.

Doğrulama:
- SQLite: 102 geçti, 1 atlandı; 585 assertion.
- MariaDB 11.4: 103 geçti; 587 assertion.
- MariaDB gerçek satır kilidi entegrasyon testi başarılı.
- [PR #1](https://github.com/mertugurlutan/Navira/pull/1)

PR #61 ile bu eksik kapatıldı: iki bağımsız PHP/Laravel süreci üzerinden gerçek eşzamanlı assignment/deactivation HTTP istekleri test edilir; MariaDB ve SQLite CI sonuçları PR #61 kaydında yer alır.

## NAV-002 — Entegrasyon idempotency kapsamı

**Durum: Tamamlandı; PR #2 squash merge edildi.**

Önceki yapıda `integration_requests.idempotency_key` firma tenant'ı genelinde benzersizdi. Farklı entegrasyon token'larının aynı anahtarı kullanması durumunda istekler birbirinin iş kaydını döndürebiliyordu.

Düzeltmede:
1. `integration_api_token_id` alanı eklendi.
2. Benzersizlik `integration_api_token_id + idempotency_key` birleşimine taşındı.
3. Idempotency sorguları ve kayıtları token ID ile sınırlandırıldı.
4. Farklı token'ların aynı anahtarı bağımsız kullanmasını doğrulayan feature testi eklendi.
5. Entegrasyon dokümantasyonu güncellendi.

Eski kayıtların token sahipliği önceki şemada tutulmadığı için migration bunları silmez ve token ID alanını `NULL` bırakır. Bu kayıtlar yeni token kapsamındaki tekrar kontrolüne dahil edilmez; böylece başka bir entegrasyonun iş kaydı yanlışlıkla döndürülmez.

Doğrulama: [CI #35 — SQLite ve MariaDB başarılı](https://github.com/mertugurlutan/Navira/actions/runs/47341046273).  
PR: [#2 — NAV-002](https://github.com/mertugurlutan/Navira/pull/2).

## NAV-003 — İş geçmişinde kişisel veri anonimleştirme

**Durum: Tamamlandı; PR #3 squash merge edildi.**

### Bulgu

`privacy:anonymize` komutu saklama süresi dolmuş kapalı işlerin `jobs` tablosundaki müşteri verilerini anonimleştiriyordu ancak `job_edit_events.changes` JSON alanındaki eski/yeni kişisel değerleri bırakıyordu. Böylece müşteri bilgileri ana kayıttan temizlense bile düzenleme geçmişinde kalabiliyordu.

### Uygulanan değişiklikler

1. Anonimleştirme komutu, kapalı ve saklama süresi dolmuş işleri 500'lük gruplar halinde işler.
2. İş kaydının anonimleştirilmesi ve ilgili düzenleme geçmişinin temizlenmesi aynı transaction içinde yapılır.
3. Ana iş kaydındaki adres ve koordinatlar, bu kolonlar zorunlu olduğu için nötr `Anonim`/`0` değerleriyle değiştirilir; düzenleme geçmişindeki müşteri adı/telefonu, bildirim bilgileri, adresler, koordinatlar, uçuş numarası ve not alanlarının `from`/`to` değerleri `NULL` yapılır.
4. Olay satırları, aktör, zaman damgası, değişen alan adları ve kişisel olmayan değişiklikler (ör. durum ve fiyat) korunur.
5. Saklama süresi dolmamış işler ve onların geçmiş kayıtları değiştirilmez.
6. Eski geçmiş satırlarının silinmediğini ve denetim bilgisinin korunduğunu doğrulayan feature testi eklendi.

### Doğrulama ve tamamlanma

- [x] Anonimleştirme komutu güncellendi
- [x] Geçmiş kayıtları için redaksiyon testi eklendi
- [x] SQLite feature testleri
- [x] MariaDB 11.4 feature testleri
- [x] PR CI kontrolleri — [CI #42 başarılı](https://github.com/mertugurlutan/Navira/actions/runs/47341046273)
- [x] PR incelemesi ve merge — [PR #3](https://github.com/mertugurlutan/Navira/pull/3)

Merge commit: `f4615f56177b577dcd3848360fb01fd990342d1f`.

## NAV-004 — Uzak yedekleme başarı işaretçisi

**Durum: Tamamlandı; PR #5 squash merge edildi.**

### Bulgu

`scripts/backup.sh` uzak yedekleme için tanımlanan `BACKUP_POST_HOOK` çalışmadan önce `last_success` işaretçisini yazıyordu. Uzak kopyalama/hook başarısız olsa bile sistem yedeği güncel sanabilirdi.

### Uygulanan değişiklikler

1. `BACKUP_POST_HOOK` başarı işaretçisi yazılmadan önce çalıştırılır.
2. Hook başarısız olursa komut hata ile sonlanır.
3. Hook başarısızlığında önceki `last_success` değeri korunur.
4. Hook başarılı ve başarısız senaryolarını doğrulayan testler eklendi.

### Doğrulama

- [x] Başarılı hook senaryosu
- [x] Başarısız hook senaryosu ve eski başarı işaretçisinin korunması
- [x] CI kontrolleri başarılı
- [x] PR #5 merge edildi

PR: [#5 — NAV-004](https://github.com/mertugurlutan/Navira/pull/5).  
Merge commit: `3b3dbd3e7b611fb3221f3aa6197c6b0237215340`.

## NAV-005 — Restore test geçici veritabanı temizliği

**Durum: Tamamlandı; PR #6 squash merge edildi.**

### Bulgu

`scripts/restore-test.sh` içinde oluşturulan `restoretest_<db>_<pid>` geçici veritabanları, SQL import veya tablo karşılaştırma hatasında `set -e` nedeniyle cleanup satırına ulaşılmadan kalabiliyordu.

### Uygulanan değişiklikler

1. Oluşturulacak geçici veritabanları takip listesine alınır.
2. `EXIT` trap üzerinden başarılı veya başarısız her çıkışta takip edilen veritabanları için `DROP DATABASE IF EXISTS` cleanup işlemi denenir.
3. Asıl işlem hatasının exit status değeri korunur.
4. Cleanup hataları stderr'e raporlanır; normalde başarılı işlemde cleanup başarısızsa komut başarısız sonuç verir.
5. HUP/INT/TERM sinyalleri için kontrollü çıkış kodları tanımlanır.
6. Mock MySQL client ile başarılı cleanup, SQL import hatası sonrası cleanup ve cleanup hatasının raporlanması senaryoları test edilir.

### Doğrulama

- [x] Restore test scratch database cleanup regresyon testi
- [x] Backup hook success marker testi
- [x] Laravel feature tests (SQLite)
- [x] Laravel feature tests (MariaDB)
- [x] Tüm NAV-005 CI kontrolleri başarılı — [GitHub Actions run](https://github.com/mertugurlutan/Navira/actions/runs/47353730248)
- [x] PR #6 squash merge edildi

PR: [#6 — NAV-005](https://github.com/mertugurlutan/Navira/pull/6).  
Merge commit: `1fc977d2e09e3bd90e336c9979396c6be17bfa96`.

## KVKK — Yolcu verisi saklama politikası (NAV-006)

- Operasyonel yolcu kişisel verileri için varsayılan saklama süresi 12 aydır; süre tamamlanan/kapalı işin yolculuk tarihi (`pickup_at`) esas alınarak hesaplanır.
- Bu 12 ay, KVKK'da belirlenmiş genel bir kanuni süre değil; amaçla sınırlılık ve veri minimizasyonu esaslarıyla belirlenen ürün varsayılanıdır. Firmalar daha uzun süreyi ancak somut ve belgelenmiş mevzuat/iş ihtiyacı varsa seçmelidir.
- Fatura, muhasebe ve mevzuat gereği saklanması gereken taşıma belgeleri bu operasyonel anonimleştirme süresinden ayrıdır; ilgili yasal süreleri boyunca ayrı tutulmalıdır.
- Mevcut NULL saklama ayarları 12 aya taşınır; yeni tenant kayıtları 12 ay varsayılanıyla başlar; firma yöneticisinin boş değerle saklama politikasını devre dışı bırakması engellenir.

## Yayın öncesi / operasyonel işler

Proje henüz canlıya alınmadığı için aşağıdaki işler açık kalmaktadır:
- [ ] Alan adı seçimi (`navira.app` veya `navira.com`)
- [ ] Hosting, DNS ve SSL yapılandırması
- [ ] Canlı ortam API ve entegrasyon testleri
- [ ] Canlı veritabanı yedekleme, geri yükleme ve izleme kontrolleri

## Sonraki teknik iyileştirme notları

- [ ] NAV-001 için endpoint seviyesinde iki ayrı HTTP isteğiyle uçtan uca eşzamanlılık testi eklenmesi.

---

Kod değişikliği, CI doğrulaması ve ana dala merge edilmesi birbirinden ayrı aşamalar olarak izlenir. PR onayı olmadan `main` dalına değişiklik yapılmaz.


## 2026-12-07 — Kişisel veri erişim denetimi kapsamı (PR #42–#44)

| PR | Kapsam | Sonuç |
|---|---|---|
| [#42](https://github.com/mertugurlutan/Navira/pull/42) | CRM profil/listeleri, kullanıcı/şoför ve transfer erişimleri, raporlar, iş geçmişi ve workspace okumaları | Merge edildi; CI başarılı |
| [#43](https://github.com/mertugurlutan/Navira/pull/43) | Workspace ve dönem raporu dışa aktarımları, araç gideri listesi ve makbuz indirme erişimleri | Merge edildi; CI başarılı |
| [#44](https://github.com/mertugurlutan/Navira/pull/44) | Araç/kayıtlı yer listeleri, workspace plan/muhasebe/karşılamacı, CRM ticari işler/defter/uçuş/uyarı/servis, entegrasyon token listesi, profil, finans geçmişi, iş ortakları ve kullanıcı giriş IP listeleri | Merge edildi; CI başarılı |

PR #44 merge commit: 290d717bfecc2eacd9cd24ed8df8cd468fcedf4b. CI run [47703443594](https://github.com/mertugurlutan/Navira/actions/runs/47703443594) tamamlandı: SQLite ve MariaDB feature testleri, mobil bağımlılık/tip/test kontrolleri, Gitleaks, backup hook ve restore scratch DB cleanup kontrollerinin tamamı başarılı.

Erişim kayıtları yanıt gövdesini veya kişisel alan değerlerini saklamaz; olay türü, kapsam/ilgili kayıt kimliği, adet, aktör, IP ve zaman gibi denetim metaverileriyle sınırlıdır. PR #56 ile gerçek `routes/api.php` GET envanteri `RecordCrmActivity`, `PlatformAuthenticate` ve controller içi `PersonalDataLog` kayıtlarıyla karşılaştırıldı. Mevcut authenticated hassas GET uçlarında eksik kayıt yolu bulunmadı; CRM belge listesi, workspace export ve araç gider makbuzu için controller-level audit regresyon testi eklendi.

## 2026-12-07 — Platform ve kalan erişim denetimi (PR #46–#48)

| PR | Kapsam | Sonuç |
|---|---|---|
| [#46](https://github.com/mertugurlutan/Navira/pull/46) | CRM duyuru, aktivite ve şema GET okumalarının denetimi | Merge edildi; CI başarılı |
| [#47](https://github.com/mertugurlutan/Navira/pull/47) | Şirket ayarları GET okumasının denetimi | Merge edildi; CI başarılı |
| [#48](https://github.com/mertugurlutan/Navira/pull/48) | Platform yöneticisinin kendi profil, tenant ve tenant admin listesi okumaları için merkezi `platform_data_access_logs` tablosu | Merge edildi; CI başarılı |

PR #48 merkezi platform veritabanında aktör, eylem, kapsam/tenant kimliği, kayıt adedi, IP ve zaman metaverilerini tutar; yanıt gövdesini veya kişisel veri değerlerini kaydetmez. Platform kullanıcısı silinirse denetim geçmişi FK `nullOnDelete` ile korunur. CI run [47707699313](https://github.com/mertugurlutan/Navira/actions/runs/47707699313) tamamlandı; SQLite, MariaDB, mobil, Gitleaks, backup hook ve restore cleanup kontrolleri başarılı.

## 2026-12-07 — Şifreli yedek ve restore desteği (PR #51)

PR #51 ile `scripts/backup.sh` age recipient üzerinden tüm DB dump'larını ve dosya arşivini tek şifreli pakete alır; `BACKUP_ENCRYPTION_REQUIRED=true` zorunluluğu, production readiness kontrolleri ve `scripts/restore-test.sh` şifreli açma/restore desteği eklenmiştir. PR #51 merge edildi; CI run [47710164625](https://github.com/mertugurlutan/Navira/actions/runs/47710164625) SQLite, MariaDB, mobil, Gitleaks, backup hook ve restore cleanup kontrollerinde başarılı. Eski plaintext yedekler otomatik şifrelenmez; PR #53 `scripts/encrypt-existing-backup.sh` ile checksum doğrulayıp yedek setini dönüştürme desteği ekler. Üretim öncesi gerçek anahtarlarla geçiş ve retention kararı gerekir. Private age identity uygulama sunucusunda tutulmamalıdır.

## 2026-12-07 — Google Places adres arama denetimi (PR #52)

Başarılı `places/autocomplete` ve `places/details/{placeId}` çağrıları tenant `personal_data_access_logs` tablosuna aktör, eylem, `provider:google_places`, sonuç adedi, IP ve zaman metaverisiyle kaydedilir. Arama metni, session token veya place ID loga yazılmaz. PR #52 merge edildi; CI run [47710893352](https://github.com/mertugurlutan/Navira/actions/runs/47710893352) SQLite, MariaDB, mobil, Gitleaks, backup hook ve restore cleanup kontrollerinde başarılı.

## 2026-12-07 — Tarihsel plaintext yedekleri dönüştürme (PR #53)

`scripts/encrypt-existing-backup.sh`, mevcut yedek setinin SHA256 manifestini ve gzip dosyalarını doğrular, age public recipient ile tek arşive alır, ancak başarılı şifreleme sonrasında plaintext SQL/storage dosyalarını kaldırır. Age hatasında plaintext korunur. PR #53 merge edildi; CI run [47711525934](https://github.com/mertugurlutan/Navira/actions/runs/47711525934) tüm kontrollerde başarılı.

## 2026-12-07 — APP_KEY rotasyonu (PR #54)

`APP_PREVIOUS_KEYS` desteği ve `app:rotate-encryption-key` komutu eklendi. Komut merkezi `platform_users.totp_secret` ve `integration_api_tokens.signature_secret` alanları ile tenant `users.phone`, `drivers.license_no`, `crm_records.details` ve `crm_profiles.details` hassas alanlarını yeni APP_KEY ile tekrar şifreler. `--dry-run` yalnızca kapsam sayar; gerçek rotasyon batch transaction'larıyla yürütülür ve hata halinde eski anahtarlar korunur. Tenant'lar merkezi DB cursor'ı açık tutmadan 50'lik gruplar halinde işlenir. PR #54 CI run [47773065937](https://github.com/mertugurlutan/Navira/actions/runs/47773065937) tamamlandı: SQLite 146 geçti/1 atlandı (979 assertion), MariaDB 147 geçti (981 assertion); mobil, Gitleaks, backup hook ve restore cleanup kontrolleri de başarılı. Merge commit: `2d9b73b1645912f79b64c89bde1ede3f33de0a34`.

## 2026-12-07 — Route envanteri ve controller-level audit testleri (PR #56)

`backend/routes/api.php` içindeki authenticated GET uçları, `RecordCrmActivity`, `PlatformAuthenticate` ve controller içi `PersonalDataLog` kayıtlarıyla karşılaştırıldı. CRM belge listeleme/indirme, workspace dışa aktarma, araç gider listesi/makbuz indirme yolları ayrı ayrı incelendi. PR #56 ile CRM belge listeleme, workspace export ve araç gider makbuzu indirme olaylarının aktör, kapsam/ilgili kayıt kimliği ve kayıt adediyle loglandığını; içerik veya dosya verisinin loga girmediğini doğrulayan test eklendi. Mevcut route envanterinde denetimsiz authenticated hassas GET bulunmadı. CI run [47773896366](https://github.com/mertugurlutan/Navira/actions/runs/47773896366) başarılı: SQLite 147 geçti/1 atlandı (993 assertion), MariaDB 148 geçti (995 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı. PR #56 merge commit: `861e73bcac88ecc6178a374d21937a736ebd47be`.

## 2026-12-07 — Audit route guard ve NAV-001 endpoint lock order (PR #58–#59)

PR #58 ile 39 tenant ve 3 platform authenticated GET route için CI route-inventory guard eklendi. Yeni veya değişen GET route, açık envanter incelemesi yapılmadan CI'dan geçemez; tenant uçlarının `RecordCrmActivity`, platform uçlarının `PlatformAuthenticate` middleware'inden geçtiği ve controller-level audit route action'larının beklenen controller'larda kaldığı doğrulanır. PR #58 CI run [47774738529](https://github.com/mertugurlutan/Navira/actions/runs/47774738529) tüm kontrollerde başarılı; MariaDB 149 test geçti (1049 assertion). Merge commit: `3ebb6d19ee8464039f50052bbaddf2d5d1e851ca`.

PR #59 ile gerçek API istekleri üzerinden job assignment, driver deactivation ve company-user deactivation endpoint'lerinin SQL kilit sırası doğrulandı: önce `drivers`, ardından `users`. Mevcut iki bağlantılı row-lock blocking testi de korunuyor. Bu test eşzamanlı iki HTTP isteğini henüz çalıştırmıyor; paralel HTTP yarış testi ayrı açık iş olarak tutuluyor. PR #59 CI run [47775502261](https://github.com/mertugurlutan/Navira/actions/runs/47775502261) başarılı: SQLite 148 geçti/2 atlandı (1047 assertion), MariaDB 150 geçti (1062 assertion); mobil, Gitleaks, backup hook ve restore cleanup kontrolleri de başarılı. Merge commit: `20a991f0abb68d96b249348f51ad787ce21e29f0`.

## 2026-12-07 — NAV-001 gerçek eşzamanlı HTTP yarışı (PR #61)

PR #61 ile iki ayrı PHP/Laravel süreci üzerinden gerçek API kernel istekleri aynı anda çalıştırıldı. Test, parent bağlantıda şoför satırını kilitleyip hem atama hem pasifleştirme isteklerinin aynı kilide ulaştığını doğruladıktan sonra kilidi serbest bırakır. Her iki olası yarış sonucu da kontrol edilir: atama kazanırsa pasifleştirme açık iş nedeniyle reddedilir; pasifleştirme kazanırsa atama pasif şoför nedeniyle reddedilir. Böylece aynı şoförün aynı anda atanıp devre dışı kalması engellenir.

PR #61 CI run [47777445490](https://github.com/mertugurlutan/Navira/actions/runs/47777445490) tüm kontrollerde başarılı: MariaDB 151 test geçti (1078 assertion); SQLite 148 geçti/3 atlandı (1047 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı. Test SQLite'ta bağımsız DB bağlantısı gerektirdiği için atlanır; MariaDB'de gerçek eşzamanlı isteklerle çalışır. Aynı PR, restore-test cleanup testindeki sahte MySQL istemcisinin SQL pipe'ını tüketmemesi nedeniyle oluşan `sed: Broken pipe` flakiness'ini de giderdi. Merge commit: `e176d96f0da923431ecb3eae4d9de2902b53520d`.

## 2026-12-07 — Production readiness kuyruk ve yedek kontrolleri (PR #63)

PR #63 ile `app:production-readiness` kontrolü güçlendirildi. Kuyruk gecikmesi hesabı aktif worker tarafından rezerve edilmiş işleri artık yanlışlıkla gecikmiş saymaz; yalnızca 10 dakikadan eski ve rezerve edilmemiş işler FAIL üretir. Queue tablosu yoksa/okunamıyorsa sistem sağlıklı PASS vermez. `failed_jobs` tablosu bulunamazsa sıfır başarısız iş varsayılmaz, WARN verilir. Bozuk veya okunamayan backup success marker ve bozuk scheduler heartbeat komutu çökertmek yerine ilgili readiness kontrolünü FAIL yapar.

PR #63 CI run [47778834952](https://github.com/mertugurlutan/Navira/actions/runs/47778834952) tüm kontrollerde başarılı: MariaDB 156 test geçti (1090 assertion); SQLite 153 geçti/3 atlandı (1060 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı. Merge commit: `949e0faa4f9605932f225b9f9709f223c30172a4`.

## 2026-12-07 — Production anahtar, domain ve age recipient doğrulaması (PR #65)

PR #65 ile readiness kontrolleri yalnızca biçimsel önek kontrolünden çıkarıldı. `APP_KEY` strict Base64 olarak çözülür ve seçili AES cipher'ın beklediği 16/32 byte uzunluğuyla eşleşmelidir. `APP_URL` HTTPS yanında geçerli gerçek hostname olmalı; localhost, IP adresleri ve reserved example/test domain'leri reddedilir. `BACKUP_AGE_RECIPIENT` için age Bech32 karakter kümesi, uzunluk ve checksum doğrulanır. Age recipient tenant DB kontrollerinden önce global config'ten alınır.

PR #65 CI run [47781526509](https://github.com/mertugurlutan/Navira/actions/runs/47781526509) tüm kontrollerde başarılı: MariaDB 159 test geçti (1102 assertion); SQLite 156 geçti/3 atlandı (1071 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı. Merge commit: `06e04de65824dbb91b91a5ab8d08160f957181e8`.

## 2026-12-07 — KVKK saklama teknik kontrolleri (PR #68–#70)

- PR #68: `privacy:access-log-retention-report [--tenant=ID]` tenant ve platform erişim loglarını eylem bazında, yalnızca aggregate yaş bantlarıyla raporlar. IP, aktör veya detay göstermez; hiçbir kayıt silmez.
- PR #69: CRM belgelerine tür, amaç, hukuki dayanak, saklama başlangıç/bitişi, legal hold/gerekçe ve inceleme zamanı eklendi. İncelenmemiş veya hukuki bekletmedeki belgeler silinemez; asgari saklama tarihi dolmadan manuel silme engellenir. Web belge arşivine inceleme formu eklendi.
- PR #70: İmha kayıtları (`privacy_anonymize_jobs`, `privacy_anonymize_driver_locations`, `crm_document_delete`) ayrı sınıfa alındı ve en az 3 yıl korunması gerektiği raporda belirtilir. Diğer erişim olayları ve belge yönetim olayları politika kararı bekleyen sınıflarda gösterilir. Otomatik prune kapalıdır.

## 2026-12-07 — Şifreli restore ve mobil zayıf bağlantı doğrulaması (PR #71–#72)

- PR #71: scripts/restore.sh age şifreli yedek paketini checksum doğrulamasıyla açıp tek veritabanını geri yükleyebilir; şifresiz eski setlerle uyumludur. Etkileşimli DB adı onayı, geçerli DB adı kontrolü ve ayrı age identity gerektirir. CI testi gerçek age anahtar çifti üretir; şifreli/şifresiz manuel restore ve restore-test.sh akışlarını çalıştırır, yanlış identity'nin DB komutuna ulaşmadan reddedildiğini doğrular. Dosya arşivi manuel DB restore komutuyla otomatik açılmaz.
- PR #71 CI run [47787571790](https://github.com/mertugurlutan/Navira/actions/runs/47787571790) tüm kontrollerde başarılı.
- PR #72: Mobil zayıf bağlantıda iş listesi başarılı güncellendiyse yardımcı şoför/araç/kayıtlı yer isteklerinin başarısızlığı bu listeyi kaybettirmez; son eşitleme zamanı görünür. Tenant/kullanıcı/tarih kapsamlı SecureStore önbelleği 24 saat sonra temizlenir. Çevrimdışı yazma kuyruğu ve otomatik mutation retry yoktur.
- PR #72 CI run [47788160164](https://github.com/mertugurlutan/Navira/actions/runs/47788160164): SQLite 161 geçti/3 atlandı (1129 assertion), MariaDB 164 geçti (1160 assertion); mobil typecheck ve runtime testleri, Android+iOS Expo JS export, web JavaScript syntax, Gitleaks, backup/restore kontrolleri başarılı.

## Güncel açık kararlar ve canlı ortam bağımlılıkları

1. Hazırlanan CRM Belge Saklama Matrisi Taslağı'nı veri sorumlusu/hukuk/İK/muhasebe ile onaylamak; diğer erişim logları ve operasyonel audit olaylarının sürelerini amaç bazında belirlemek. Otomatik prune kapalı kalacak.
2. Üretim APP_KEY, APP_PREVIOUS_KEYS, age recipient/identity ve off-site yedek depolamasını gerçek güvenli ortamlarda yapılandırmak; gerçek anahtarlarla kontrollü rotasyon/restore provası yapmak.
3. DB disk/TDE şifrelemesini, hosting, DNS/SSL, gerçek API servis anahtarları ve push kimlik bilgilerini canlı ortam hazır olduğunda doğrulamak.
4. EAS proje UUID'si ve Expo/Apple/Google hesap erişimi sağlandığında imzalı Android/iOS build, gerçek cihaz/push testleri ve mağaza dağıtımını yapmak.

Detaylar: [7 Aralık 2026 proje raporu](PROJECT_REPORT_2026-12-07.md).


## 2026-12-07 — Firma personeli için zorunlu TOTP (PR #74)

- `company_admin` ve `operator` rollerinde parola sonrası TOTP veya tek kullanımlık kurtarma kodu web ve mobil girişte zorunludur. Platform yöneticilerindeki mevcut TOTP koruması korunmuştur; şoför ve karşılama rolleri ayrı politika değerlendirmesi için kapsam dışıdır.
- Tenant migration'ı `users.totp_secret`, etkinleştirme zamanı, son kullanılan TOTP adımı ve hash'li kurtarma kodlarını ekler. Gizli anahtar Laravel şifrelemesiyle saklanır; APP_KEY rotasyon komutu bu alanı da yeniden şifreler.
- `tenant:2fa:setup` komutu kurulum kodunu doğrulamadan etkinleştirme yapmaz. Reset işlemi açık onay ister, yeni kurtarma kodlarını bir kez gösterir ve mevcut oturumları iptal eder. Zorunlu personel 2FA'sı kullanıcı tarafından kapatılamaz.
- TOTP tekrar kullanımı satır kilidi altında engellenir; kurtarma kodları tek kullanımlıdır. Login throttling mevcut parola/TOTP/kurtarma akışına uygulanır.
- SQLite: 169 geçti, 3 atlandı (1155 assertion). MariaDB: 172 geçti (1186 assertion). Mobil dependency/runtime/Android+iOS Expo export, Gitleaks tam geçmiş taraması ve backup/restore kontrolleri başarılı.
- [PR #74](https://github.com/mertugurlutan/Navira/pull/74) ana dala alındı.
- Eski iki-IP web kısıtı bilinçli olarak kaldırılmadı. TOTP gerçek personel hesaplarıyla canlıya alınıp doğrulandıktan sonra kaldırılması ayrı değişikliktir.

## Açık, canlı dışı sahip/onay gerektiren işler

- GitHub deposu şu anda public. Tam geçmiş Gitleaks taraması başarılıdır; buna rağmen depo Private yapılmalıdır. Bağlı GitHub işlemleri repository visibility güncellemesini sunmuyor; depo sahibi Settings → General → Danger Zone üzerinden değiştirmelidir.
- CRM belge saklama matrisi taslağı hazırdır; veri sorumlusu, hukuk, İK ve muhasebe onayı beklenir. Otomatik CRM belge silme ve erişim logu prune kapalı kalır.
