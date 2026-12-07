# Navira — KVKK Veri Envanteri ve Saklama/İmha Değerlendirmesi

## Teknik kapanış durumu

Uygulama tarafındaki KVKK teknik kapsamı tamamlanmıştır: hassas alan şifreleme, hassas okuma ve belge erişim denetimi, kapalı transfer anonimleştirmesi, edit geçmişi redaksiyonu, CRM belge sınıflandırma/inceleme/legal hold, toplu ve salt-okunur saklama raporları, imha kaydı sınıflandırması ve regresyon testleri ana dala alınmıştır.

Bu tamamlanma hukuki politika onayı anlamına gelmez. Veri sorumlusu rolü, her belge türünün işleme şartı ve nihai saklama süresi müşteri/şirket özelinde yetkili hukuk, İK ve muhasebe tarafından kararlaştırılmalıdır. O kararlar gelene kadar CRM belge otomatik silme ve genel erişim logu otomatik prune devre dışıdır. Bu dokümandaki süre önerileri otomatik olarak yasal zorunluluk sayılmamalıdır.


> Durum: Teknik kontroller uygulanmış ve test edilmiştir; veri sorumlusu tarafından onaylanmış nihai hukuki saklama politikası değildir.  
> Son inceleme: 7 Aralık 2026 (PR #68–#70, #73 ve #75 teknik kontrolleri/dokümantasyon dahil)  
> Kapsam: Navira tenant uygulamasında tutulan transfer, CRM, belge, erişim ve anonimleştirme kayıtları.

## 1. Amaç ve temel ilkeler

Bu belge, Navira'da hangi veri gruplarının bulunduğunu, mevcut teknik saklama davranışını ve henüz karara bağlanmamış saklama sürelerini görünür kılar.

- Kişisel veriler yalnızca belirli, açık ve meşru amaçlarla; amaç için gerekli süre boyunca tutulmalıdır.
- Kanuni saklama yükümlülüğü olan muhasebe/ticari kayıtlar, operasyonel yolcu verilerinin saklama süresinden ayrılmalıdır.
- Bir belgenin geçerlilik tarihi (expires_on), o belgedeki kişisel verinin saklama/imha tarihi değildir.
- Bir veri kategorisi için hukuki sebep veya somut iş ihtiyacı sona erdiğinde veri silinmeli, yok edilmeli veya geri döndürülemeyecek şekilde anonimleştirilmelidir.
- Saklama süresi dolan bir kaydı otomatik silmeden önce belge/işlem türü, yasal dayanak, devam eden uyuşmazlık ve muhafaza yükümlülüğü kontrol edilmelidir.

KVKK kapsamındaki veri sorumlusu/veri işleyen rolleri, müşteri sözleşmeleri ve veri işleme ekleri ayrıca doğrulanmalıdır. Bu doküman tek başına hukuki rol tayini yapmaz.

## 2. Mevzuat çerçevesi

### KVKK ve silme-imha yönetmeliği

6698 sayılı KVKK'nın genel ilkeleri, kişisel verilerin ilgili mevzuatta öngörülen veya işlendikleri amaç için gerekli olan süre kadar muhafaza edilmesini gerektirir. Tek bir genel saklama süresi yoktur; süre veri kategorisi ve işleme amacı bazında belirlenmelidir.

Kişisel Verilerin Silinmesi, Yok Edilmesi veya Anonim Hale Getirilmesi Hakkında Yönetmelik bakımından:

- **Madde 7/3:** Silme, yok etme ve anonimleştirme işlemlerinin tamamı kayıt altına alınır; bu işlem kayıtları, diğer hukuki yükümlülükler hariç, en az 3 yıl saklanır.
- **Madde 11/1-2:** Saklama ve imha politikası hazırlamakla yükümlü veri sorumlusu, imha yükümlülüğünün doğduğu tarihi izleyen ilk periyodik imhada işlem yapar; periyodik imha aralığı 6 ayı geçemez.
- **Madde 11/3:** Saklama ve imha politikası hazırlama yükümlülüğü bulunmayan veri sorumlusu, imha yükümlülüğünün doğduğu tarihten itibaren 3 ay içinde işlem yapar.
- **Madde 12:** İşleme şartları tamamen ortadan kalkmışsa ilgili kişinin silme/yok etme talebi en geç 30 gün içinde sonuçlandırılır. İşleme şartları devam ediyorsa ret gerekçesi açıklanmalıdır.

Politika hazırlama yükümlülüğü, VERBİS kayıt yükümlülüğü ve ilgili istisnalar dikkate alınarak veri sorumlusu bazında belirlenmelidir. Politika hazırlama yükümlülüğü bulunmaması, silme/imha yükümlülüğünü ortadan kaldırmaz.

### Mali ve ticari kayıtlar

- **VUK Madde 253:** VUK kapsamında defter tutmak zorunda olanlar, tuttukları defterleri ve ilgili belgeleri ilgili oldukları yılı takip eden takvim yılından başlayarak 5 yıl saklar.
- **TTK Madde 82:** Tacirin maddede sayılan ticari defter, envanter, bilanço, finansal tablo, ticari yazışma ve dayanak belgeleri için 10 yıllık saklama yükümlülüğü öngörülür. Süre, ilgili kaydın/evrakın oluştuğu veya ilgili işlemin gerçekleştiği takvim yılının bitiminden başlar.

Bu süreler, Navira'daki her cari karta, her sürücü belgesine veya her CRM dosyasına otomatik olarak uygulanamaz. Yalnızca ilgili kanunların kapsamına giren defter ve belgeler için, şirketin mükellef/tacir statüsü ve belgenin niteliği dikkate alınarak uygulanmalıdır. VUK ve TTK kapsamlarının çakıştığı kayıtlar için muhasebe/hukuk danışmanı tarafından kayıt türü bazında teyit alınmalıdır.

## 3. Mevcut teknik envanter

| Veri grubu | Örnek alanlar | Mevcut saklama/işleme davranışı | Değerlendirme |
|---|---|---|---|
| Transfer/yolcu operasyon verisi | Yolcu adı/telefonu, alış-varış adresi/koordinatı, uçuş, notlar | Tenant bazlı data_retention_months; kapalı transferlerde pickup_at tarihine göre anonimleştirme | 12 ay varsayılan ürün politikasıdır; kanuni genel süre değildir |
| Transfer düzenleme geçmişi | Değişen alanlar, eski/yeni değerler, aktör ve zaman | Kişisel alan değerleri anonimleştirilir; olay/aktör/zaman ve kişisel olmayan değişiklikler korunur | Anonimleştirme kayıtları ayrıca denetlenir |
| Şoför profili | Kimlik no, doğum tarihi, e-posta, ehliyet no, IBAN, notlar | CRM profil hassas alanları Laravel Crypt ile şifrelenir; ayrıca eski `drivers.license_no` alanı da PR #40 ile şifrelenir | Saklama süresi ve hukuki dayanak kategori bazında belirlenmedi |
| Araç profili | Şasi no, ruhsat no, notlar | Laravel Crypt ile alan bazlı şifreleme | Araç sahipliği/iş ilişkisi ve belge niteliğine göre süre belirlenmeli |
| Cari kartlar | Telefon, e-posta, vergi/kimlik no, adres, IBAN, notlar | Laravel Crypt ile alan bazlı şifreleme | Ticari kayıt ile iletişim/CRM verisi ayrıştırılmalı |
| CRM belgeleri | Kimlik, ehliyet, ruhsat, sigorta, SRC ve benzeri dosyalar | Tenant'a özel özel depolama; `document_type`, `purpose`, `legal_basis`, `retention_started_on`, `retention_until`, nullable `legal_hold`, gerekçe ve `retention_reviewed_at` alanları; `expires_on` yalnızca uyarı üretir | PR #69 ile teknik sınıflandırma/inceleme ve hukuki bekletme akışı eklendi; hukuki süre kararı veri sorumlusuna ait, otomatik silme kapalı |
| Kişisel veri erişim kayıtları | Aktör, eylem, kayıt kapsamı, IP, zaman, adet | PR #68 ile tenant/platform bazında aggregate yaş raporu; PR #70 ile imha, operasyonel audit ve erişim olayı sınıfları; otomatik prune yok | İmha işlem kayıtları en az 3 yıl; diğer sınıfların süreleri veri sorumlusu onayı bekliyor |
| Entegrasyon ve uygulama kayıtları | Token/istek referansı, teknik olaylar | Tenant izolasyonu ve mevcut teknik loglar | Loglarda kişisel veri bulunup bulunmadığı ayrıca izlenmeli |

## 4. Mevcut otomatik anonimleştirme

Komut: privacy:anonymize  
Zamanlama: Her gün 02:45  
Kod: backend/app/Console/Commands/AnonymizeExpiredPersonalDataCommand.php

Komut, tenant bazında saklama ayarı tanımlıysa yalnızca completed, cancelled ve no_show durumundaki transferleri, pickup_at tarihi saklama eşiğinden eski olduğunda işler.

İşlem kapsamı:

- Yolcu adı ve telefonunu anonimleştirir.
- Alış-varış adresi ve koordinatlarını nötr değerlerle değiştirir.
- Uçuş, not, bildirim ve karşılamacı notu gibi müşteri/seyahatle bağlantılı alanları temizler.
- job_events içindeki GPS koordinatlarını kaldırır.
- job_edit_events.changes içindeki kişisel alanların eski/yeni değerlerini iç içe JSON yapılarında da redakte eder.
- anonymized_at işaretini yazar.
- Her başarılı anonimleştirme grubu için personal_data_access_logs tablosuna privacy_anonymize_jobs kaydı ekler.
- Eşik tarihinden eski sürücü konumlarını temizler ve privacy_anonymize_driver_locations denetim kaydı oluşturur.
- İşlem gruplarını transaction içinde yürütür; --dry-run yalnızca sayım yapar ve denetim kaydı yazmaz.

Bu komut CRM sürücü profillerini, cari kartları veya CRM belge dosyalarını otomatik silmez/anonimleştirmez.

## 5. Önerilen saklama matrisi ve karar durumu

| Veri kategorisi | Önerilen yaklaşım | Süre/başlangıç | Karar |
|---|---|---|---|
| Kapalı transfer operasyon verisi | Amaç için gerekli en kısa operasyonel süre sonunda anonimleştir | Mevcut varsayılan 12 ay; pickup_at üzerinden | Mevcut ürün varsayılanı; şirket bazında belgelenmeli |
| Transfer edit/audit geçmişi | Kişisel değerleri anonimleştir, kişisel olmayan işlem geçmişini koru | İlgili transferin anonimleştirilmesiyle | Uygulandı |
| Sürücü kimlik/ehliyet/yeterlilik belgeleri | İş ilişkisi, yasal zorunluluk ve olası uyuşmazlık ihtiyacı bazında ayrı sınıflandır | Henüz süre belirlenmedi | Hukuk/İK/muhasebe teyidi gerekli |
| Sürücü IBAN ve ödeme bilgisi | Ödeme ve muhasebe kayıtlarından ayrıştır; gereksiz kopyaları sil | İlgili mali kayıt için geçerli yasal süre; diğer kopyalar amaç sona erince | Hukuk/muhasebe teyidi gerekli |
| Araç ruhsat/şasi/sigorta belgeleri | Araç/iş ilişkisi ve belge türü bazında sınıflandır | Henüz süre belirlenmedi | Hukuk/operasyon teyidi gerekli |
| Cari iletişim ve CRM bilgileri | Aktif ilişki ve meşru amaç sürdüğü müddetçe; sonra gözden geçir | İlişki bitişi + belgelenmiş ihtiyaç; otomatik süre tanımlı değil | Ticari kayıtlarla ayrıştırılmalı |
| Fatura, ticari defter ve dayanak belgeleri | VUK/TTK kapsamına göre muhafaza; operasyonel anonimleştirmeden ayrı tut | İlgili kayıt için 5 yıl (VUK) veya 10 yıl (TTK) kapsamı teyit edilerek | Muhasebe/hukuk sınıflandırması gerekli |
| CRM belgeleri | Belge türü, geçerlilik ve hukuki saklama gerekçesi ayrı tutulmalı | Henüz süre belirlenmedi; expires_on silme tarihi değildir | Otomatik silme kapalı kalmalı |
| İmha/anonimleştirme işlem kayıtları | Erişimi sınırlı denetim kaydı olarak sakla | En az 3 yıl | Yönetmelik Madde 7/3 |
| Diğer erişim logları | Amaç, güvenlik ve denetim ihtiyacına göre süre belirle | Ürün için 3 yıl başlangıç önerisi; genel kanuni zorunluluk olarak yorumlanmamalı | Ayrı politika kararı gerekli |

**Önemli:** Kimlik, pasaport, ehliyet, ruhsat, sigorta veya SRC dosyaları için genel ve tek bir saklama süresi varsayılmamalıdır. Belge türü, veri sorumlusunun rolü, işleme amacı, ilgili özel mevzuat ve hukuki uyuşmazlık/ibraz ihtiyacı doğrulanmadan otomatik silme yapılmamalıdır.

**Mevcut log saklama durumu:** `privacy:access-log-retention-report` tenant ve platform kayıtlarını yalnızca toplu sayım/yaş bantlarıyla raporlar; detay, IP veya aktör kimliği göstermez. PR #70 `privacy.destruction_actions` içinde `privacy_anonymize_jobs`, `privacy_anonymize_driver_locations` ve `crm_document_delete` olaylarını en az 3 yıl korunacak imha kayıtları olarak sınıflandırır. Diğer erişim olayları `access_event_policy_pending`, belge yükleme/saklama metaverisi güncellemeleri `operational_audit_review` olarak raporlanır. Diğer loglar için süre henüz belirlenmemiştir; `automatic_pruning_enabled=false` ve hiçbir otomatik silme görevi yoktur. Hukuki süreler ve veri sorumlusu onayı olmadan prune açılmamalıdır.

## 6. Teknik güvenlik ve anahtar yönetimi

- Hassas CRM alanları Laravel Crypt ile şifrelenir; mevcut tenant kayıtları migration ile gruplar halinde dönüştürülür.
- PR #40 ile `users.phone` ve legacy `drivers.license_no` alanları da Laravel encrypted cast ile uygulama katmanında şifrelenir. İlgili sütunlar şifreli değerleri taşıyabilmek için `TEXT` tipine genişletilir; mevcut düz metin kayıtları tenant migration ile dönüştürülür.
- `users.username` ve `users.name` şifrelenmez: username kimlik doğrulama/benzersizlik, name ise ekranlarda gösterim ve sıralama için kullanılmaktadır. Bunların şifrelenmesi ayrı arama/sıralama tasarımı gerektirir.
- Şifreli değerler enc:v1: sürüm işareti taşır. Yetkili CRM API yanıtları veriyi uygulama katmanında çözer.
- Şifreleme APP_KEY değerine bağlıdır. Bu anahtar güvenli secret yönetiminde tutulmalı, yedeklenmeli ve erişimi sınırlandırılmalıdır.
- APP_KEY kaybı veya plansız rotasyonu, mevcut şifreli verilerin çözülememesine neden olabilir. PR #54 ile `APP_PREVIOUS_KEYS` ve `app:rotate-encryption-key` komutu eklendi. Komut merkezi `platform_users.totp_secret` / `integration_api_tokens.signature_secret` alanlarını ve tenant `users.phone`, `drivers.license_no`, `crm_records.details`, `crm_profiles.details` alanlarını yeni APP_KEY ile yeniden şifreler. `--dry-run` veri değiştirmeden kapsam sayar; gerçek işlem 100 kayıtlık transaction batch'leri ve tenant başına güvenli bağlantı geçişi kullanır. Önce eski anahtar `APP_PREVIOUS_KEYS` içinde tutulmalı, dry-run ve yedek/restore denemesi yapılmalı, ardından rotasyon çalıştırılmalı; eski anahtar ancak ona bağlı yedekler ve diğer ciphertext'ler artık geri yüklenmeyecek/çözülmeyecek hale geldikten sonra kaldırılmalıdır. PR #54 CI run [47773065937](https://github.com/mertugurlutan/Navira/actions/runs/47773065937) SQLite ve MariaDB regresyonlarını başarıyla tamamladı.
- Bu kod değişikliği veritabanı sunucusunun disk/TDE şifrelemesini kanıtlamaz. PR #51 ile `scripts/backup.sh` age public recipient kullanarak DB dump'ları ve dosya arşivini tek bir şifreli `backup.tar.gz.age` paketine alır; şifreli modda plaintext dump'lar yedek setinden kaldırılır. `BACKUP_ENCRYPTION_REQUIRED=true` production readiness kontrolünde zorunlu tutulur. `scripts/restore-test.sh` şifreli paketin checksum'unu doğrular, uygulama sunucusunda tutulmayan `BACKUP_AGE_IDENTITY_FILE` ile açar ve geçici DB'lere restore testi yapar. Önceden oluşturulmuş eski plaintext yedekler otomatik şifrelenmez; PR #53 ile `scripts/encrypt-existing-backup.sh` aracı checksum doğrulaması sonrası tek tek yedek setlerini şifreli pakete dönüştürür ve plaintext dump/storage dosyalarını kaldırır. Eski yedekler güvenli şekilde dönüştürülmeli veya saklama politikasına göre imha edilmelidir. Üretim ortamında age anahtarının kurulumu ve gerçek yedek/restore denemesi ayrıca yapılmalıdır.
- Cari ad/unvan ve operasyonel arama için kullanılan bazı tanımlayıcı alanlar bu PR kapsamındaki alan bazlı şifrelemeye dahil değildir; erişim kontrolü ve veri minimizasyonu ayrıca uygulanmalıdır.
- `users.name` ve `users.username` normal sütunlarda kalır; ekranlarda gösterim/sıralama ve kimlik doğrulama/benzersizlik için gereklidir. Bu alanlar için ayrı arama/sıralama tasarımı olmadan şifreleme yapılmamalıdır.
- `users.phone` ve `drivers.license_no` PR #40 ile şifrelenir; migration eski düz metin değerlerini dönüştürür. Şifreli cast kullanımı nedeniyle doğrudan SQL filtreleri/raporları bu alanları çözemez; yeni sorgu gereksinimleri model katmanı üzerinden tasarlanmalıdır.


## 7. Erişim denetimi kapsamı — 7 Aralık 2026

PR #42–#48, PR #52 ve PR #56 ile başarılı hassas okuma, dışa aktarma ve Google Places adres arama işlemlerinin denetim kapsamı genişletilmiştir. Olay sınıfları CRM belge listeleme/indirme/silme; cari, sürücü ve araç profilleri; transfer ve iş geçmişi; workspace, karşılamacı ve kullanıcı/şoför listeleri; rapor ve finans verileri; araç gideri/makbuz; araçlar ve kayıtlı yerler; CRM ticari işler/defter/uçuş/belge uyarıları/servis ayarları; entegrasyon token metadata ve kendi profil görüntülemesini; Google Places autocomplete ve place details çağrılarında yalnızca sağlayıcı/eylem/adet/aktör/IP/zaman metaverisini (arama metni veya place ID olmadan); ayrıca platform yöneticisi kendi profilini, tenant listesini ve tenant yöneticisi listesini görüntülediğinde merkezi platform denetim kaydını içerir.

Denetim kaydı yanıt içeriğini, kişisel alan değerlerini veya istek gövdesini içermez. Olay türü, gerekli kayıt kapsamı/kimliği, kayıt adedi, aktör, IP ve zaman gibi metaverilerle sınırlıdır. PR #44 CI run [47703443594](https://github.com/mertugurlutan/Navira/actions/runs/47703443594), PR #48 CI run [47707699313](https://github.com/mertugurlutan/Navira/actions/runs/47707699313), PR #51 CI run [47710164625](https://github.com/mertugurlutan/Navira/actions/runs/47710164625) ve PR #52 CI run [47710893352](https://github.com/mertugurlutan/Navira/actions/runs/47710893352) SQLite, MariaDB, mobil, Gitleaks, backup hook ve restore cleanup kontrollerinde başarılıdır. PR #46 CRM duyuru/aktivite/şema okumalarını, PR #47 şirket ayarları okumasını; PR #48 ise `platform_data_access_logs` merkezi tablosu üzerinden `platform_own_profile_view`, `platform_tenant_list` ve `platform_tenant_admin_list` olaylarını eklemiştir. Platform denetim tablosundaki platform kullanıcı FK'si kullanıcı silinse de geçmiş kayıtları korumak için `nullOnDelete` davranışındadır. PR #52, Google Places autocomplete/details çağrılarında yalnızca `provider:google_places` kapsamı ve sonuç sayısını loglar; arama metni, session token ve place ID kaydedilmez. PR #56 ile gerçek `routes/api.php` GET envanteri middleware ve controller-level log yollarıyla karşılaştırıldı; mevcut authenticated hassas GET uçlarında denetimsiz yol bulunmadı. `crm/documents` listeleme, `workspace/export/{kind}` ve `vehicle-expenses/{id}/receipt` controller-level logları için test eklendi. CI run [47773896366](https://github.com/mertugurlutan/Navira/actions/runs/47773896366) SQLite ve MariaDB testlerinde başarılıdır. PR #58 route-inventory guard'ı yeni authenticated GET uçlarının audit kapsamı incelenmeden eklenmesini CI'da engeller. PR #59 ise atama ve iki devre dışı bırakma endpoint'inin driver→user SQL kilit sırasını MariaDB'de doğrular; bu, erişim loglarının saklama süresinden bağımsız bir eşzamanlılık kontrolüdür.

7 Aralık 2026 route envanteri karşılaştırmasında mevcut authenticated hassas GET uçlarının tamamı middleware veya controller-level log mekanizmasına eşleşti. Bu sonuç gelecekte yeni route eklenmesiyle oluşabilecek boşlukları önlemez; PR #58 ile route-inventory guard eklendi; yeni authenticated GET route'ların açık envantere eklenmesi ve middleware/controller audit stratejisinin incelenmesi CI tarafından zorunlu tutulur. Guard'ın yeni route'ların gerçek log üretimini otomatik doğrulamadığı durumlar için endpoint-level audit regresyonları korunmalıdır.

## 8. Teknik uygulama durumu ve açık hukuki kararlar

### PR #68 — Erişim logu yaş envanteri

`privacy:access-log-retention-report [--tenant=ID]` tenant ve merkezi platform erişim loglarını eylem bazında toplu olarak listeler. Sadece adet, en eski/en yeni zaman ve 12 ay/3 yıl yaş bantlarını gösterir; IP, aktör, detay veya satır içeriklerini seçmez ve kayıt silmez.

### PR #69 — CRM belge sınıflandırma ve legal hold

Yeni belge alanları: `document_type`, `purpose`, `legal_basis`, `retention_started_on`, `retention_until`, nullable `legal_hold`, `legal_hold_reason`, `retention_reviewed_at`. Eski dosyalar `unclassified` ve bekletme durumu `unreviewed` olarak kalır. Firma yöneticisi belge arşivinden sınıflandırmayı ve incelemeyi tamamlayabilir. Belge silme; inceleme zamanı, tür, amaç, hukuki dayanak, açıkça `legal_hold=false` ve varsa asgari saklama tarihinin dolmasını gerektirir. Hukuki bekletmedeki veya incelenmemiş belge silinemez. Otomatik belge silme yoktur.

### PR #70 — Erişim logu sınıfları

`privacy.destruction_actions`: `privacy_anonymize_jobs`, `privacy_anonymize_driver_locations`, `crm_document_delete`; en az 3 yıllık koruma. `operational_audit_review` ve `access_event_policy_pending` sınıflarının saklama süreleri onay bekler. Hiçbir log için otomatik prune etkin değildir.

## 9. Açık hukuki ve operasyonel kararlar

Belge türü bazlı ilk çalışma için [CRM Belge Saklama Matrisi Taslağı](CRM_DOCUMENT_RETENTION_MATRIX_DRAFT.md) hazırlandı. Taslak, VUK/TTK kapsamını yalnızca ilgili kayıtlarla sınırlar; süreleri otomatik sisteme uygulamaz ve veri sorumlusu/hukuk/muhasebe onayı bekler.

- [ ] Veri sorumlusu/veri işleyen rolleri ve müşteri sözleşmeleri teyit edilsin.
- [ ] Sürücü, araç, cari ve CRM belge türleri için amaç, hukuki sebep, veri sahibi grubu ve alıcı gruplarını içeren ayrıntılı işleme envanteri hazırlansın.
- [ ] Sürücü kimlik/ehliyet/SRC/psikoteknik, araç ruhsat/sigorta ve cari vergi/IBAN alanları için muhasebe, İK ve hukuk görüşüyle süreler kararlaştırılsın.
- [ ] Belge türü bazında saklama süreleri, hukuki dayanak ve amaçlar hukuk/İK/muhasebe ile teyit edilerek veri sorumlusu tarafından onaylansın; teknik alanlar ve legal hold akışı PR #69 ile hazır.
- [ ] İlgili kişi başvuruları için 30 günlük cevap süresi, doğrulama, karar, imha ve üçüncü taraflara bildirim akışı tanımlansın.
- [ ] İmha kayıtlarının en az 3 yıl korunması için yedekler ve log saklama politikası doğrulansın.
- [ ] `access_event_policy_pending` ve `operational_audit_review` sınıfları için amaç bazlı saklama süresi, erişim yetkisi, dışa aktarma ve imha akışı veri sorumlusu tarafından kararlaştırılsın; 3 yıl tüm erişim kayıtları için otomatik kanuni süre olarak kabul edilmesin.
- [x] PR #71 ile age şifreli ve plaintext yedek setlerinden manuel DB restore ve `restore-test.sh` otomasyonu CI'da gerçek geçici age identity ile doğrulandı; yanlış identity yıkıcı DB komutuna ulaşmadan reddediliyor. [ ] age public recipient ve ayrı restore identity üretim ortamında güvenli biçimde yapılandırılsın; eski plaintext yedek setleri `scripts/encrypt-existing-backup.sh` ile dönüştürülüp saklama politikasına göre güvenli şekilde ele alınsın.
- [ ] APP_KEY rotasyon prosedürünü gerçek üretim benzeri ortamda prova et: `APP_PREVIOUS_KEYS` tanımla, dry-run yap, şifreli yedek alıp restore et, rotasyonu çalıştır ve yeni anahtar tek başına iken kritik verileri doğrula; eski anahtarı yalnızca bağlı yedeklerin saklama süresi dolduktan sonra kaldır.
- [ ] Şifreli yedek gerçek üretim benzeri ortamda geri yüklensin; veritabanı disk şifrelemesi, APP_KEY saklama/rotasyon ve felaket kurtarma prosedürü canlı altyapıda test edilsin.
- [ ] Nihai saklama ve imha politikası veri sorumlusu tarafından onaylansın; teknik otomasyon ancak bu onaydan sonra belge türleri için ayrı ayrı test edilerek açılsın.

## 10. Kaynaklar

- KVKK — [Kişisel Verilerin Silinmesi, Yok Edilmesi veya Anonim Hale Getirilmesi Hakkında Yönetmelik](https://www.kvkk.gov.tr/Icerik/5441/KISISEL-VERILERIN-SILINMESI-YOK-EDILMESI-VEYA-ANONIM-HALE-GETIRILMESI-HAKKINDA-YONETMELIK)
- KVKK — [Kişisel Verilerin Silinmesi, Yok Edilmesi veya Anonim Hale Getirilmesi](https://www.kvkk.gov.tr/Icerik/2038/kisisel-verilerin-silinmesi-yok-edilmesi-veya-anonim-hale-getirilmesi)
- KVKK — [KVKK Hakkında Sıkça Sorulan Sorular: muhafaza süresi ilkesi](https://kvkk.gov.tr/Icerik/4196/Kisisel-Verilerin-Korunmasi-Kanunu-Hakkinda-Sikca-Sorulan-Sorular)
- Gelir İdaresi Başkanlığı — [VUK Madde 253: defter ve belgeleri muhafaza](https://gib.gov.tr/mevzuat/kanun/434/madde/7153)
- TBMM — [6102 sayılı Türk Ticaret Kanunu, Madde 82](https://www5.tbmm.gov.tr/tutanaklar/KANUNLAR_KARARLAR/kanuntbmmc095/kanuntbmmc095/kanuntbmmc09506102.pdf)

Bu belge teknik durum ve mevzuat kaynaklarına dayalı bir çalışma taslağıdır; her Navira müşterisinin somut faaliyetleri, mükellef/tacir statüsü ve veri işleme amaçları için hukuk ve muhasebe danışmanının onayı gerekir.
