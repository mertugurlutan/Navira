# Navira — Proje Teknik Raporu

> Rapor tarihi: 7 Aralık 2026  
> Repository: mertugurlutan/Navira  
> İncelenen ana dal: main  
> Son tamamlanan değişiklik: PR #75

## 1. Yönetici özeti

**7 Aralık kapanış eki:** PR #73 ile CRM belge saklama matrisi taslağı, PR #74 ile firma yöneticisi/operatör TOTP güvenliği ve PR #75 ile proje durumu/üretim öncesi dokümantasyon tamamlanmıştır. PR #75'in tüm CI işleri başarılıdır. Kod ve test kapsamındaki teknik/KVKK işleri tamamlanmış; geriye veri sorumlusu/hukuk/İK/muhasebe onayı, GitHub deposunu Private yapma ve canlı ortam/harici hesap adımları kalmıştır. KVKK otomatik CRM belge silme ve genel erişim logu prune, hukuki saklama kararı olmadan kapalı tutulur.


Navira'nın mevcut mimarisi korunarak güvenlik, veri gizliliği, denetim izi ve operasyonel dayanıklılık eksikleri adım adım kapatılmıştır. Bu rapor tarihi itibarıyla PR #48 dahil erişim denetimi çalışmaları ana dala alınmıştır. PR #51 ile şifreli yedek/restore desteği eklenmiş ve CI'nin tüm kontrolleri başarıyla tamamlanmıştır. PR #52 ile Google Places aramalarının sorgu içeriğini kaydetmeden denetim izi tutulması tamamlanmış; PR #54 ile kontrollü APP_KEY rotasyonu aracı eklenip doğrulanmış; PR #56 ile controller-level audit regresyonları, PR #58 ile authenticated GET route-inventory guard, PR #59 ile NAV-001 assignment/deactivation endpoint lock-order testleri, PR #61 ile iki ayrı HTTP süreciyle gerçek eşzamanlı atama/pasifleştirme yarışı, PR #63 ile production-readiness kuyruk ve yedek kontrollerinin hata dayanıklılığı, PR #65 ile APP_KEY/APP_URL/age recipient doğrulaması, PR #68 ile read-only erişim logu yaş raporu, PR #69 ile CRM belge sınıflandırma/legal hold akışı, PR #70 ile erişim logu sınıfları, PR #71 ile age şifreli manuel restore, PR #72 ile mobil zayıf bağlantı/offline önbellek güvenliği ve PR #73 ile CRM belge saklama matrisi taslağı tamamlanmıştır.

Proje hâlâ geliştirme/üretim öncesi aşamadadır. Kod deposundaki testlerin başarılı olması; canlı hosting, DNS, SSL, üretim sırları, gerçek servis sağlayıcıları veya gerçek cihaz dağıtımının doğrulandığı anlamına gelmez.

## 2. Bu rapor döneminde tamamlanan iş

### PR #46–#48 — Kalan tenant ve platform okuma uçlarının denetlenmesi

- PR #46: CRM duyuru, aktivite ve şema GET okumaları denetlenir.
- PR #47: Şirket ayarları GET okuması denetlenir.
- PR #48: Platform yöneticisinin kendi profilini, tenant listesini ve tenant admin listesini okuması merkezi `platform_data_access_logs` tablosuna kaydedilir; platform kullanıcısı silinse de geçmiş FK `nullOnDelete` ile korunur.

**PR bağlantıları:** [#46](https://github.com/mertugurlutan/Navira/pull/46) · [#47](https://github.com/mertugurlutan/Navira/pull/47) · [#48](https://github.com/mertugurlutan/Navira/pull/48)

### PR #44 — Hassas okuma uçlarının denetlenmesi

- Araçlar, kayıtlı yerler, operasyon planı, workspace muhasebe/karşılamacı listeleri.
- CRM ticari işler, defter, uçuş verisi, belge uyarıları ve servis ayarları.
- Entegrasyon token metadata listesi ve kendi profilini görüntüleme.
- Finans iş geçmişi, workspace iş ortakları ve şirket kullanıcısının giriş IP geçmişi.
- Yanıt verisini veya kişisel alan değerlerini loglamadan kayıt sayısını ve gerekli kapsam bilgisini tutan sayaç yaklaşımı.

**Merge:** [PR #44](https://github.com/mertugurlutan/Navira/pull/44)  
**Merge commit:** 290d717bfecc2eacd9cd24ed8df8cd468fcedf4b

### CI doğrulaması

PR #48 için [GitHub Actions run 47707699313](https://github.com/mertugurlutan/Navira/actions/runs/47707699313), PR #51 için [GitHub Actions run 47710164625](https://github.com/mertugurlutan/Navira/actions/runs/47710164625) başarıyla tamamlanmıştır. PR #52 için [GitHub Actions run 47710893352](https://github.com/mertugurlutan/Navira/actions/runs/47710893352) tüm kontrollerde başarılıdır. PR #53 için [GitHub Actions run 47711525934](https://github.com/mertugurlutan/Navira/actions/runs/47711525934) tüm kontrollerde başarılıdır. PR #54 için [GitHub Actions run 47773065937](https://github.com/mertugurlutan/Navira/actions/runs/47773065937) tüm kontrollerde başarılıdır: SQLite 146 geçti/1 atlandı (979 assertion), MariaDB 147 geçti (981 assertion), mobil kontroller, Gitleaks, backup hook ve restore cleanup başarılı. PR #56 için [GitHub Actions run 47773896366](https://github.com/mertugurlutan/Navira/actions/runs/47773896366) tüm kontrollerde başarılıdır: SQLite 147 geçti/1 atlandı (993 assertion), MariaDB 148 geçti (995 assertion), mobil kontroller, Gitleaks, backup hook ve restore cleanup başarılı.

[GitHub Actions run 47703443594](https://github.com/mertugurlutan/Navira/actions/runs/47703443594) başarıyla tamamlandı:

- Laravel feature testleri — SQLite: başarılı.
- Laravel feature testleri — MariaDB: başarılı.
- Mobil bağımlılık denetimi, TypeScript tip kontrolü ve birim testleri: başarılı.
- Gitleaks tam geçmiş taraması: başarılı.
- Backup hook başarı işaretçisi testi: başarılı.
- Restore test geçici veritabanı temizliği: başarılı.

### PR #51 — Şifreli yedek ve geri yükleme desteği

- `scripts/backup.sh`, `BACKUP_AGE_RECIPIENT` tanımlandığında DB dump'ları ve tenant dosyalarını tek `backup.tar.gz.age` arşivinde şifreler; plaintext ara dosyaları yedek setinden kaldırır.
- `BACKUP_ENCRYPTION_REQUIRED=true` eksik recipient ile yedek üretimini engeller.
- `scripts/restore-test.sh`, şifreli arşiv checksum'unu doğrular, ayrı tutulan `BACKUP_AGE_IDENTITY_FILE` ile açar ve scratch DB restore karşılaştırmasını yapar; eski plaintext yedek formatı da desteklenir.
- Production readiness; encryption flag, age kurulumu, recipient ve en son yedek setinin şifreli olmasını kontrol eder.
- Cron'un Laravel `.env` dosyasını otomatik yüklememesi için `BACKUP_ENV_FILE` üzerinden root-owned `0600` shell ortam dosyası desteklenir.
- Eski plaintext yedekler otomatik dönüştürülmez; güvenli geçiş/retention işlemi üretim öncesi yapılmalıdır.

**PR:** [#51 — Encrypt backup archives and verify encrypted restores](https://github.com/mertugurlutan/Navira/pull/51). Merge edildi; [CI run 47710164625](https://github.com/mertugurlutan/Navira/actions/runs/47710164625) tüm kontrollerde başarılı.

### PR #54 — APP_KEY rotasyonu

- Laravel `APP_PREVIOUS_KEYS` ile eski şifreli veriyi açmaya devam ederken yeni `APP_KEY` ile tüm uygulama verisini yeniden şifreleme komutu eklendi.
- Merkezi TOTP ve HMAC imza sırları; tenant telefon, sürücü ehliyet ve CRM hassas JSON alanları kapsanır.
- `--dry-run` kapsam sayımı yapar; decryption/schema hatasında ilgili batch/tenant durur. Eski anahtarlar eski backup setleri expire olana kadar tutulmalıdır.

**PR:** [#54 — Rotate application encryption key safely](https://github.com/mertugurlutan/Navira/pull/54). Merge edildi; merge commit `2d9b73b1645912f79b64c89bde1ede3f33de0a34`. [CI run 47773065937](https://github.com/mertugurlutan/Navira/actions/runs/47773065937) tüm kontrollerde başarılı.

### PR #53 — Tarihsel yedekleri şifreleme aracı

- `scripts/encrypt-existing-backup.sh` mevcut plaintext backup setinin SHA256 manifestini ve gzip bütünlüğünü doğrular.
- age ile tek şifreli arşiv üretir; ancak başarılı şifreleme sonrasında plaintext SQL dump, storage arşivi ve DB listesi kaldırılır.
- age işlemi başarısızsa plaintext kaynak dosyalar korunur; zaten şifreli setlerde checksum doğrulaması yaparak idempotent çalışır.

**PR:** [#53 — Encrypt historical plaintext backup sets](https://github.com/mertugurlutan/Navira/pull/53). Merge edildi; [CI run 47711525934](https://github.com/mertugurlutan/Navira/actions/runs/47711525934) tüm kontrollerde başarılı.

### PR #52 — Google Places adres arama denetimi

- Başarılı autocomplete ve place details GET istekleri `personal_data_access_logs` içine kaydedilir.
- Yalnızca aktör, eylem, `provider:google_places`, sonuç adedi, IP ve zaman metaverisi saklanır.
- Arama metni, session token ve place ID loglanmaz.

**PR:** [#52 — Audit Google Places address lookups](https://github.com/mertugurlutan/Navira/pull/52). Merge edildi; [CI run 47710893352](https://github.com/mertugurlutan/Navira/actions/runs/47710893352) tüm kontrollerde başarılı.


PR #54 doğrulama notu: key rotation regresyon testi, yeni anahtar tek başına kaldığında merkezi TOTP/HMAC sırları ile tenant telefon/ehliyet ve CRM hassas alanlarının çözülebildiğini; dry-run sırasında ciphertext'in değişmediğini doğrular.

### PR #56 — Route envanteri ve controller-level audit regresyonları

- `backend/routes/api.php` içindeki authenticated GET uçları, middleware ve controller-level `PersonalDataLog` kayıtlarıyla karşılaştırıldı; mevcut authenticated hassas GET uçlarında denetimsiz route bulunmadı.
- CRM belge listesi, workspace export ve araç gider makbuzu indirme logları için actor/scope/count doğrulayan test eklendi; dosya veya kişisel veri içeriğinin loga girmediği doğrulandı.
- **PR:** [#56 — Add regression coverage for controller-level personal data reads](https://github.com/mertugurlutan/Navira/pull/56). Merge edildi; commit `861e73bcac88ecc6178a374d21937a736ebd47be`.

### PR #58 — Authenticated GET route-inventory guard

- 39 tenant ve 3 platform GET route açık envantere alındı.
- Tenant GET uçlarının `RecordCrmActivity`, platform GET uçlarının `PlatformAuthenticate` middleware'inden geçtiği doğrulanıyor.
- Yeni/değişen GET route envanter güncellemesi ve audit stratejisi incelemesi olmadan CI'dan geçemiyor.
- **PR:** [#58 — Guard authenticated GET route audit coverage](https://github.com/mertugurlutan/Navira/pull/58). Merge edildi; commit `3ebb6d19ee8464039f50052bbaddf2d5d1e851ca`. CI run [47774738529](https://github.com/mertugurlutan/Navira/actions/runs/47774738529) başarılı.

### PR #59 — NAV-001 endpoint lock-order regresyonu

- Job assignment, driver deactivation ve company-user deactivation gerçek API endpoint'leri üzerinden çağrıldı.
- MariaDB query listener ile tüm bu endpoint'lerde `drivers` kilidinin `users` kilidinden önce alındığı doğrulandı.
- İki bağlantılı satır-kilidi testi korunuyor. Bu, gerçek paralel HTTP isteği testi değildir; paralel yarış testi hâlâ açık.
- **PR:** [#59 — Verify driver lock order through API endpoints](https://github.com/mertugurlutan/Navira/pull/59). Merge edildi; commit `20a991f0abb68d96b249348f51ad787ce21e29f0`. CI run [47775502261](https://github.com/mertugurlutan/Navira/actions/runs/47775502261) başarılı: SQLite 148 geçti/2 atlandı (1047 assertion), MariaDB 150 geçti (1062 assertion).

### PR #61 — Gerçek eşzamanlı NAV-001 HTTP regresyonu

- İki bağımsız PHP/Laravel süreci, aynı şoför için atama ve pasifleştirme endpoint'lerine eşzamanlı istek gönderir.
- Parent bağlantı şoför satırını kilitler; iki isteğin de aynı satır kilidine ulaştığı doğrulanmadan kilit serbest bırakılmaz.
- Atama kazanırsa açık iş nedeniyle pasifleştirme reddedilir; pasifleştirme kazanırsa pasif şoför nedeniyle atama reddedilir. Son DB durumu da iki olasılık için doğrulanır.
- PR #59 endpoint-level driver→user kilit sırası testi ve iki bağlantılı row-lock testi korunur.
- **PR:** [#61 — Test concurrent driver assignment and deactivation requests](https://github.com/mertugurlutan/Navira/pull/61). Merge commit `e176d96f0da923431ecb3eae4d9de2902b53520d`. CI run [47777445490](https://github.com/mertugurlutan/Navira/actions/runs/47777445490) başarılı: MariaDB 151 geçti (1078 assertion), SQLite 148 geçti/3 atlandı (1047 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı.
- PR #61 ayrıca restore-test cleanup sahte MySQL istemcisinin pipe girdisini tüketmesini sağlayarak `sed: Broken pipe` test flakiness'ini giderdi.

### PR #63 — Production readiness false-positive ve bozuk marker kontrolleri

- Queue backlog kontrolü yalnızca `reserved_at IS NULL` olan ve 10 dakikadan eski işleri sayar; aktif worker'ın rezerve ettiği işler gecikmiş sayılmaz.
- Queue tablosu yok/okunamazsa queue sağlığı PASS vermez.
- `failed_jobs` tablosu yok/okunamazsa `0 failed jobs` varsayımı yapılmaz; görünür WARN üretilir.
- Bozuk backup success marker ve scheduler heartbeat, komutu fatal error ile düşürmek yerine readiness FAIL sonucuna dönüşür.
- **PR:** [#63 — Harden production readiness queue and backup checks](https://github.com/mertugurlutan/Navira/pull/63). Merge commit `949e0faa4f9605932f225b9f9709f223c30172a4`. CI run [47778834952](https://github.com/mertugurlutan/Navira/actions/runs/47778834952) başarılı: MariaDB 156 geçti (1090 assertion), SQLite 153 geçti/3 atlandı (1060 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı.

### PR #65 — Production APP_KEY, APP_URL ve age recipient doğrulaması

- `APP_KEY` strict Base64 olarak çözülür ve `app.cipher` ayarına göre 16 veya 32 byte uzunluğunda olmalıdır.
- `APP_URL` için HTTPS yeterli sayılmaz: geçerli hostname istenir; localhost, IP literal ve reserved example/test domain'leri reddedilir.
- `BACKUP_AGE_RECIPIENT` için `age1` public recipient biçimi, karakter kümesi, uzunluk ve Bech32 checksum doğrulanır.
- Tenant DB kontrolü sırasında tenancy bootstrapper'larının bağlantı bağlamı değiştirmesinden etkilenmemesi için global age recipient komut başlangıcında yakalanır.
- **PR:** [#65 — Validate production APP_KEY, domain and age recipient](https://github.com/mertugurlutan/Navira/pull/65). Merge commit `06e04de65824dbb91b91a5ab8d08160f957181e8`. CI run [47781526509](https://github.com/mertugurlutan/Navira/actions/runs/47781526509) başarılı: MariaDB 159 geçti (1102 assertion), SQLite 156 geçti/3 atlandı (1071 assertion); mobil, Gitleaks, backup hook ve restore cleanup başarılı.

### PR #68–#70 — KVKK saklama teknik kontrolleri

- **PR #68:** `privacy:access-log-retention-report [--tenant=ID]` tenant ve platform erişim loglarını eylem bazında toplu yaş bantlarıyla raporlar. Yalnızca adet, en eski/en yeni zaman ve 12 ay/3 yıl sayıları gösterilir; IP, aktör veya log detayları gösterilmez. Komut read-only'dir.
- **PR #69:** CRM belgelerine `document_type`, `purpose`, `legal_basis`, `retention_started_on`, `retention_until`, nullable `legal_hold`, `legal_hold_reason` ve `retention_reviewed_at` alanları eklendi. Firma yöneticisi için belge arşivinde inceleme formu vardır. İncelenmemiş, sınıflandırılmamış, hukuki bekletmedeki veya asgari saklama tarihi dolmamış belge manuel silinemez. Otomatik silme yoktur.
- **PR #70:** İmha işlem kayıtları `privacy_anonymize_jobs`, `privacy_anonymize_driver_locations`, `crm_document_delete` eylemleriyle ayrı sınıfa alındı; en az 3 yıl koruma notu rapora yansıtılır. Diğer erişim olayları ve operasyonel audit olayları süre kararı bekleyen sınıflarda gösterilir. Otomatik prune kapalıdır.
- Bu PR'lar hukuki saklama sürelerini kendiliğinden belirlemez; belge türü, işleme amacı, müşteri/veri sorumlusu rolü ve özel mevzuat bazında nihai onay gereklidir.

### PR #71 — Şifreli manuel veritabanı restore

- scripts/restore.sh artık age şifreli arşivleri doğrular, ayrı identity ile açar ve seçilen veritabanını etkileşimli onaydan sonra geri yükler. Plaintext eski yedek setleriyle geriye uyumludur.
- Yanlış identity, checksum hatası, yedek setinde bulunmayan veritabanı adı ve geçersiz DB identifier durumlarında MySQL'e yıkıcı komut gönderilmez.
- CI gerçek age anahtar çifti üretip şifreli/şifresiz manuel restore ve restore-test.sh akışlarını çalıştırır; storage arşivinin bütünlüğünü de doğrular. Manuel DB restore komutu storage dosyalarını otomatik geri yüklemez.
- PR #71 CI run [47787571790](https://github.com/mertugurlutan/Navira/actions/runs/47787571790) başarılı; merge commit f38c2e3333ec8de578f4751eb1536aae659aaf5f.

### PR #72 — Mobil zayıf bağlantı ve paketleme doğrulaması

- İş listesi isteği başarılı olduğunda yardımcı şoför/araç/kayıtlı yer istekleri başarısız olsa bile iş listesi state'i ve şifreli cache korunur; arayüz son başarılı eşitleme saatini gösterir.
- Tenant/kullanıcı/tarih kapsamlı SecureStore önbelleği 24 saatten eskiyse okunmaz ve parçaları temizlenir. Çevrimdışı yazma kuyruğu yoktur; yazma istekleri otomatik retry edilmez.
- CI Android ve iOS Expo JS bundle export'unu, mobil TypeScript/runtime testlerini ve tüm web JavaScript dosyalarının syntax kontrolünü çalıştırır. Bu, imzalı APK/IPA veya gerçek cihaz testi değildir.
- PR #72 CI run [47788160164](https://github.com/mertugurlutan/Navira/actions/runs/47788160164) başarılı: SQLite 161 geçti/3 atlandı (1129 assertion), MariaDB 164 geçti (1160 assertion); mobil, Expo export, web syntax, Gitleaks, backup ve restore kontrolleri başarılı. Merge commit c9bbdaf43f28b73d24d31864b0704885a53d964e.

## 3. Birikmiş güvenlik ve dayanıklılık kazanımları

Önceki PR'larla ana dala alınmış temel kontroller:

- Şoför atama/pasifleştirme akışlarında transaction ve kilit sırası ile yarış koşulunun azaltılması.
- Entegrasyon idempotency anahtarlarının token bazında ayrıştırılması.
- Transfer geçmişi ve iç içe JSON düzenleme kayıtlarında kişisel verilerin anonimleştirilmesi.
- Yedekleme sonrası hook başarısızlığında yanlış başarı işaretçisi yazılmasının engellenmesi.
- Restore testlerinde hata halinde geçici veritabanlarının temizlenmesi.
- Operasyonel yolcu verisi için 12 aylık varsayılan anonimleştirme politikası (genel kanuni süre değildir).
- Ana dal koruması ve PR/CI akışı.
- Entegrasyon API v2 için HMAC imza doğrulaması ve idempotency.
- Bildirim token sahipliğinin başka kullanıcı tarafından ele geçirilmesinin engellenmesi.
- CRM belge erişimleri, profil okumaları, raporlar ve dışa aktarımlar için denetim izleri.
- CRM hassas alanları, kullanıcı telefonu ve legacy sürücü ehliyet alanının uygulama katmanında şifrelenmesi.
- Giriş denemeleri için hesap/IP bazlı hız sınırlaması ve platform yöneticisi için 2FA.

## 4. KVKK ve kişisel veri durumu

### Uygulanmış teknik kontroller

- Kapalı transferlerde süresi dolan yolcu verilerinin tenant ayarıyla anonimleştirilmesi.
- Düzenleme geçmişindeki eski/yeni kişisel değerlerin de redakte edilmesi.
- Başarılı anonimleştirme gruplarının denetim kaydıyla tutulması.
- CRM hassas alanları, users.phone ve legacy drivers.license_no alanlarının şifrelenmesi.
- Başarılı hassas okuma, belge indirme/silme, rapor ve dışa aktarma işlemlerinin metaveri bazlı loglanmasının genişletilmesi.

### Önemli hukuki/ürün ayrımları

- Operasyonel yolcu verisi için 12 ay, sistem varsayılanıdır; KVKK'nın her veri için belirlediği genel bir süre değildir.
- Yönetmelik Madde 7/3'teki en az 3 yıl, silme/yok etme/anonimleştirme işlem kayıtları içindir. Her erişim loguna otomatik olarak uygulanacak genel bir süre değildir.
- VUK 5 yıl ve TTK 10 yıl süreleri yalnızca ilgili mevzuat kapsamındaki defter/belgeler için uygulanır; her CRM alanına veya dosyasına genellenemez.
- CRM belge expires_on alanı uyarı üretir; tek başına otomatik silme tarihi değildir.
- CRM belge ve erişim logları için otomatik prune/silme şu an etkin değildir. Hukuki ve veri sorumlusu onayı olmadan açılmamalıdır.

## 5. Açık riskler ve tamamlanması gerekenler

| Öncelik | Konu | Mevcut durum / gereken karar |
|---|---|---|
| Yüksek | Erişim denetimi tamlığı | PR #56 controller-level audit regresyonları ve PR #58 route-inventory guard tamamlandı; bilinen denetimsiz authenticated GET kalmadı |
| Yüksek | CRM belge saklama | PR #69 teknik alanlar/inceleme UI/legal hold, PR #73 taslak saklama matrisi eklendi; veri sorumlusu/hukuk/İK/muhasebe onayı hâlâ gerekli; otomatik silme kapalı |
| Yüksek | APP_KEY yönetimi | Güvenli secret saklama, yedekleme, erişim ve kontrollü rotasyon prosedürü canlı ortamda doğrulanmalı |
| Yüksek | Yedek şifreleme | PR #51/#53 şifreli arşiv ve tarihsel dönüşümü, PR #71 gerçek age anahtarıyla CI manuel/otomatik restore testlerini tamamladı; gerçek off-site anahtar kurulumu ve üretim restore provası canlı ortamda bekliyor |
| Yüksek | DB at-rest şifreleme | MariaDB disk/TDE şifrelemesi kod deposundan doğrulanamaz; altyapı sağlayıcısında teyit edilmeli |
| Orta | Erişim logu saklama | PR #68 yaş raporu ve PR #70 sınıflandırma tamamlandı; imha kayıtları ≥3 yıl, diğer log süreleri veri sorumlusu kararı bekliyor; otomatik prune kapalı |
| Orta | NAV-001 eşzamanlılık | PR #59 endpoint lock order, PR #61 iki ayrı HTTP süreciyle gerçek assignment/deactivation yarışı doğrulandı |
| Orta | Canlı servis doğrulaması | Alan adı/hosting kararı sonrası API, entegrasyon ve gerçek servis anahtarı testleri yapılmalı |
| Orta | Mobil üretim/mağaza dağıtımı | PR #72 offline/weak-network davranışı ve Android/iOS Expo JS export CI'da doğrulandı; EAS project ID, imzalı build, gerçek cihaz/push ve mağaza adımları hesap/anahtar ve canlı API bekliyor |

## 6. Önerilen sonraki çalışma sırası

1. CRM Belge Saklama Matrisi Taslağı'nı veri sorumlusu/hukuk/İK/muhasebe onayına sun; PR #69 teknik alanları ve legal hold akışını sağladı.
2. Diğer erişim logları ve operasyonel audit olayları için saklama sürelerini amaç bazında kararlaştır; otomatik prune kapalı kalacak.
3. EAS project ID/credentials ve gerçek API/push anahtarları sağlandığında imzalı Android/iOS build ve gerçek cihaz doğrulaması yap.
4. APP_KEY/age identity üretim saklaması, DB disk/TDE, off-site yedek, hosting, DNS/SSL ve gerçek servis anahtarlarını canlı ortam hazır olduğunda doğrula.

## 7. Sonuç

Bu aşamada ana mimariyi değiştirmek yerine mevcut yapının güvenlik, denetim, veri koruma ve üretim öncesi readiness false-positive/yanlış yapılandırma açıklarını kapatma yaklaşımı korunmuştur. PR #46–#48 ile tenant ve platform yönetimi okuma denetimi genişletilmiş; PR #51 ile şifreli yedek/restore desteği, PR #68–#70 ile log raporlama/sınıflandırma ve CRM belge saklama metadata/korumaları, PR #71 ile şifreli manuel restore testi, PR #72 ile mobil offline ve Expo bundle CI doğrulaması, PR #73 ile belge saklama matrisi taslağı tamamlanmıştır. PR #52 Google Places adres arama metaverisi denetimini tamamlamıştır.

Bununla birlikte proje henüz canlı üretim onayı almış sayılmamalıdır. Özellikle hukuki saklama matrisi, canlı altyapı şifreleme/anahtar yönetimi ve alan adı/hosting bağımlılıkları kapanmadan üretime geçiş tamamlanmış kabul edilmemelidir.

Ayrıntılı kayıtlar: [Proje durumu](PROJECT_STATUS.md) · [KVKK envanteri ve saklama değerlendirmesi](DATA_RETENTION_AUDIT.md) · [Kurulum](../KURULUM.md) · [Üretim kontrol listesi](../deploy/PRODUCTION_CHECKLIST.md)


## PR #74 — Firma personeli için zorunlu TOTP

- `company_admin` ve `operator` rolleri için web ve mobil girişte parola sonrası TOTP veya tek kullanımlık kurtarma kodu zorunlu hale getirildi. Platform yöneticilerinin mevcut TOTP koruması korunur; şoför/karşılama rolleri ayrı politika değerlendirmesi için kapsam dışıdır.
- Tenant migration'ı TOTP gizli anahtarı, etkinleştirme zamanı, son kullanılan adım ve kurtarma kodu hash'lerini ekler. Gizli anahtar şifreli saklanır ve APP_KEY rotasyon komutuyla yeniden şifrelenir.
- `tenant:2fa:setup <firma-kodu> <kullanıcı-adı>` komutu authenticator kodunu doğrulamadan enrollment yapmaz. Yeniden kurulum açık onay ister; kurtarma kodlarını bir kez gösterir ve mevcut oturumları iptal eder. Kullanıcı tarafında zorunlu 2FA'yı devre dışı bırakma yoktur.
- TOTP kodunun tekrar kullanımı kilitli transaction ile engellenir; recovery code tek kullanımlıdır. Tenant izolasyonu, enrollment gerekliliği, driver istisnası, reset/session revocation ve key rotation testleri eklendi.
- CI run [47792209562](https://github.com/mertugurlutan/Navira/actions/runs/47792209562): SQLite 169 geçti/3 atlandı (1155 assertion), MariaDB 172 geçti (1186 assertion); mobil dependency/runtime ve Android/iOS Expo export, Gitleaks full-history, backup hook ve restore cleanup kontrolleri başarılı.
- PR #74 merge commit: `90c5afbde2553eabe7cd2bc832c0f14064e8da50`.
- IP binding bu PR'de kaldırılmadı. Gerçek personel TOTP enrollment ve web/mobil/recovery testleri canlı ortamda başarıyla doğrulandıktan sonra ayrı PR ile kaldırılacak.
