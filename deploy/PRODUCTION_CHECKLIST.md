# Üretim devreye alma kontrolü

Bu depo üretim sağlayıcısına henüz bağlanmadı. Aşağıdaki değerler belirlenip erişimler verilmeden gerçek bir deploy yapılamaz.

## Ön koşullar

- Linux sunucu, DNS alan adı ve HTTPS sertifikası; `APP_URL=https://...`.
- Üretim MariaDB, `artius_app` DML ve `artius_admin` migration/onboarding hesapları; ayrı, uzun parolalar.
- `.env.production.example` üzerinden gerçek `backend/.env`; `APP_DEBUG=false`, güçlü `APP_KEY`, gerçek DB parolaları ve `DB_ADMIN_CONNECTION=mysql_admin`.
- Uygulama sunucusundan ayrı bir yedek hedefi. **Mevcut `scripts/backup.sh` yedekleri şifrelemez; üretim öncesi dosya seviyesinde şifreli arşiv ve anahtarı ayrı tutan geri yükleme akışı uygulanıp test edilmelidir.** `BACKUP_POST_HOOK` tek başına yerel yedekleri şifrelemez. `last_success` işaret dosyasının da readiness tarafından görüldüğünü doğrula.
- SMTP/rapor e-postası ve Google Maps anahtarları gibi kullanılacak dış servislerin gerçek değerleri.
- Deploy sonrası Laravel queue worker ve zamanlayıcı için `deploy/artius-queue.service` ve cron kurulumu.

## Deploy ve operasyon

1. DNS, TLS, sunucu güvenlik duvarı, DB ağı ve dosya izinlerini yapılandır.
2. `scripts/deploy.sh` çalıştır; merkezi ve tenant migration'ları, cache ve readiness adımlarının başarılı olmasını sağla.
3. `php artisan app:production-readiness` çıktısındaki her FAIL'i gider. WARN'ları kullanılan özelliklere ve kabul edilen operasyona göre kapat.
4. Queue worker'ı etkinleştir (`systemctl enable --now artius-queue`) ve cron'a `* * * * * cd /srv/artius/backend && php artisan schedule:run` ekle.
5. Uygulamayı gerçek bir demo tenant ile doğrula: giriş, transfer oluşturma/düzenleme, şoför atama ve durum geçişleri, e-posta raporu, dosya yükleme ve dış API idempotency.
6. Yedek cron'unu kur; `scripts/restore-test.sh` çalıştırarak veritabanı geri yüklemesini doğrula. Yedeklerden birini uygulama sunucusu dışından erişilebilir depoda kontrol et.
7. Üretim öncesi PHPUnit, frontend smoke ve mobile typecheck/build çıktılarının temiz olduğunu kayda al.

Gerçek alan adı, sunucu hesabı, DB sağlayıcısı ve uzak yedek hedefi bu çalışma alanında tanımlı değil. Bu nedenle canlı deploy ve uzaktaki geri yükleme denemesi burada yapılamaz.
