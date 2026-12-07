# Üretim devreye alma kontrolü

Bu depo üretim sağlayıcısına henüz bağlanmadı. Aşağıdaki değerler belirlenip erişimler verilmeden gerçek bir deploy yapılamaz.

## Ön koşullar

- Linux sunucu, DNS alan adı ve HTTPS sertifikası; `APP_URL=https://...`.
- Üretim MariaDB, `artius_app` DML ve `artius_admin` migration/onboarding hesapları; ayrı, uzun parolalar.
- `.env.production.example` üzerinden gerçek `backend/.env`; `APP_DEBUG=false`, `APP_KEY` seçilen cipher için geçerli Base64/byte uzunluğunda, `APP_URL` gerçek HTTPS hostname'i, gerçek DB parolaları ve `DB_ADMIN_CONNECTION=mysql_admin`.
- `BACKUP_AGE_RECIPIENT` tam ve geçerli age Bech32 public recipient olmalı; yalnızca `age1` öneki yeterli değildir.
- APP_KEY rotasyonu gerekiyorsa [ENCRYPTION_KEY_ROTATION.md](../docs/ENCRYPTION_KEY_ROTATION.md) prosedürünü uygula; `APP_PREVIOUS_KEYS` eski şifreli yedekler sona ermeden kaldırılmamalı.
- `age` kurulu olmalı; `BACKUP_ENCRYPTION_REQUIRED=true` ve `BACKUP_AGE_RECIPIENT` ile public recipient tanımlanmalı. Private identity uygulama sunucusunda tutulmamalı; ayrı ve güvenli restore ortamında saklanmalı. Anahtar çifti güvenli bir makinede `age-keygen -o navira-backup-identity.txt` ile oluşturulur; public recipient `age-keygen -y navira-backup-identity.txt` çıktısıdır.
- Cron, Laravel `.env` dosyasını kendiliğinden okumaz. `/etc/artius/backup.env` adlı ayrı shell ortam dosyasına `BACKUP_DIR`, `BACKUP_ENCRYPTION_REQUIRED=true`, `BACKUP_AGE_RECIPIENT`, `MYSQL_DEFAULTS_FILE` ve gerekiyorsa `BACKUP_POST_HOOK` yaz; root sahipliği ve `chmod 600` uygula. Cron komutunda `BACKUP_ENV_FILE=/etc/artius/backup.env scripts/backup.sh` kullan.
- Uygulama sunucusundan ayrı bir yedek hedefi. `BACKUP_POST_HOOK` yalnızca şifrelenmiş yedek setini kopyalamalı; `last_success` işaret dosyasının da readiness tarafından görüldüğünü doğrula.
- SMTP/rapor e-postası ve Google Maps anahtarları gibi kullanılacak dış servislerin gerçek değerleri.
- Deploy sonrası Laravel queue worker ve zamanlayıcı için `deploy/artius-queue.service` ve cron kurulumu.

## Deploy ve operasyon

1. DNS, TLS, sunucu güvenlik duvarı, DB ağı ve dosya izinlerini yapılandır.
2. `scripts/deploy.sh` çalıştır; merkezi ve tenant migration'ları, cache ve readiness adımlarının başarılı olmasını sağla.
3. `php artisan app:production-readiness` çıktısındaki her FAIL'i gider. WARN'ları kullanılan özelliklere ve kabul edilen operasyona göre kapat. Queue backlog kontrolü yalnızca rezerve edilmemiş eski işleri sayar; `failed_jobs` tablosu okunamıyorsa bunu sıfır kabul etmez. Backup success marker ve scheduler heartbeat bozuksa readiness başarısız olur.
4. Queue worker'ı etkinleştir (`systemctl enable --now artius-queue`) ve cron'a `* * * * * cd /srv/artius/backend && php artisan schedule:run` ekle.
5. Tüm tenant migration'ları tamamlandıktan sonra her firma yöneticisi/operatör için `php artisan tenant:2fa:setup <firma-kodu> <kullanıcı-adı>` çalıştır; web ve mobil TOTP girişini, tek kullanımlık kurtarma kodunu ve reset sonrası oturum iptalini doğrula. Uygulamayı gerçek bir demo tenant ile ayrıca doğrula: transfer oluşturma/düzenleme, şoför atama ve durum geçişleri, e-posta raporu, dosya yükleme ve dış API idempotency.
6. Yedek cron'unu `BACKUP_ENV_FILE=/etc/artius/backup.env scripts/backup.sh` ile kur; bu dosyada `BACKUP_ENCRYPTION_REQUIRED=true` ve `BACKUP_AGE_RECIPIENT` tanımlı olmalı. `BACKUP_AGE_IDENTITY_FILE` ile ayrı güvenli restore ortamında `scripts/restore-test.sh` çalıştır; şifreli yedeği açıp DB tablolarını ve storage arşivini doğrula. Acil tek veritabanı geri yüklemesinde `BACKUP_AGE_IDENTITY_FILE=... scripts/restore.sh <yedek-seti> <veritabanı>` kullanılabilir; komut veritabanını değiştirir ve etkileşimli olarak DB adının tekrar yazılmasını ister. Dosya arşivi bu komutla otomatik geri yüklenmez. Yedeklerden birini uygulama sunucusu dışından erişilebilir depoda kontrol et.
7. Üretim öncesi PHPUnit, frontend smoke ve mobile typecheck/build çıktılarının temiz olduğunu kayda al. TOTP gerçek personel hesaplarında doğrulandıktan sonra iki-IP web bağlama kısıtını kaldırmak için ayrı PR hazırla.

Gerçek alan adı, sunucu hesabı, DB sağlayıcısı ve uzak yedek hedefi bu çalışma alanında tanımlı değil. Bu nedenle canlı deploy ve uzaktaki geri yükleme denemesi burada yapılamaz.
