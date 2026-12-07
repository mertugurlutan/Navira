# Firma personeli için iki aşamalı doğrulama

Navira'da `company_admin` ve `operator` rolleri için parola sonrasında TOTP doğrulaması zorunludur. Platform yöneticileri için mevcut TOTP uygulaması devam eder. Şoför ve karşılama rolleri bu zorunluluğun dışındadır.

Platform yöneticilerinin doğrulaması merkezi platform kullanıcı tablosunda tutulur; firma personelinin gizli anahtarları ise her tenant veritabanında ayrı saklanır.

## Kurulum

Mevcut tenant veritabanlarına yeni alanları uygulamadan enrollment başlatmayın. Deploy betiği merkezi ve tüm tenant migration'larını `db:migrate-all` ile çalıştırır; manuel bakımda önce `php artisan db:migrate-all --force` tamamlanmalıdır. Ardından her firma yöneticisi ve operatör hesabı için sunucu/uygulama konsolunda aşağıdaki komutu ayrı ayrı çalıştırın:

```bash
php artisan tenant:2fa:setup <firma-kodu> <kullanıcı-adı>
```

Komut:
1. Etkin firmayı ve personel hesabını doğrular.
2. Yeni bir TOTP gizli anahtarı ve `otpauth://` kurulum URI'si üretir.
3. Authenticator uygulamasında üretilen 6 haneli kodu ister; doğru kod verilmeden kurulumu etkinleştirmez.
4. Gizli anahtarı uygulama şifreleme anahtarıyla şifreleyerek saklar.
5. Tek kullanımlık kurtarma kodları üretir; yalnızca hash'lerini saklar ve düz kodları terminalde bir kez gösterir.
6. Kullanıcının mevcut oturumlarını iptal eder.

Şifreleme anahtarı döndürülürken tenant `users.totp_secret` alanı da `app:rotate-encryption-key` komutuyla yeniden şifrelenir.

Örnek demo hesapları:

```bash
php artisan tenant:2fa:setup demo demo
php artisan tenant:2fa:setup demo operasyon
```

Kurtarma kodları parola kasasında veya kontrollü bir güvenli yerde saklanmalıdır. Terminal çıktısını, ekran görüntülerini veya kurtarma kodlarını destek kayıtlarına eklemeyin.

## Giriş

Web ve mobil giriş ekranında:
- Authenticator uygulamasındaki 6 haneli kodu girin; veya
- Daha önce sakladığınız, kullanılmamış bir kurtarma kodunu girin.

TOTP kodları 30 saniyelik zaman adımlarına bağlıdır. Aynı kod tekrar kullanılamaz. Kurtarma kodu başarılı girişte tüketilir.

## Sıfırlama

Authenticator cihazı kaybolduğunda yetkili sistem yöneticisi aynı komutu yeniden çalıştırabilir. Mevcut kurulum için komut açık onay ister. Yeni kurulum tamamlandığında önceki oturumlar iptal edilir ve yeni kurtarma kodları bir kez gösterilir. Zorunlu personel 2FA'sı kullanıcı tarafından devre dışı bırakılamaz.

## Geçiş ve IP kısıtı

Eski iki-IP bağlama koruması bu sürümde kaldırılmamıştır. TOTP özelliği CI ve gerçek kullanıcı akışında doğrulanıp canlı ortama alındıktan sonra IP bağlama kaldırılması ayrı bir değişiklik olarak ele alınacaktır. Böylece canlı geçişten önce mevcut personel erişimi için ek bir risk yaratılmaz.
