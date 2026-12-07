# Mobil yayın öncesi

## Expo / EAS hesabı

1. `mobile/` klasöründe Expo hesabına giriş yap: `npx eas-cli@latest login`.
2. EAS projesini oluştur veya mevcut projeye bağla: `npx eas-cli@latest project:init`.
3. Komutun oluşturduğu gerçek UUID'yi `app.json` içindeki `expo.extra.eas.projectId` alanında sakla. `App.tsx`, Expo push tokenı alırken bunu kullanır. UUID uydurma veya başka EAS projesinin ID'sini kullanma.

## Üretim API adresi

EAS proje ortam değişkenlerine production ortamı için `EXPO_PUBLIC_API_BASE=https://<gerçek-api-alan-adı>/api/v1` ekle. Android/iOS paketine yerel IP veya HTTP API adresi koyma. Build profilleri `eas.json` içinde development, preview ve production ortamlarına bağlıdır.

## Bildirim ve mağaza kimlik bilgileri

- Expo Android push için Firebase projesi aç, FCM v1 service account JSON'unu EAS Android credentials alanına yükle.
- iOS push için Apple Developer hesabı ve APNs kimlik bilgisi gerekir; EAS credentials akışını tamamla.
- `com.artius.transfer` Android package ve iOS bundle identifier değerlerinin sahibi olduğun mağaza hesaplarında uygun olduğunu doğrula.
- Önce `npx eas-cli@latest build --profile development --platform android` ile cihazda oturum açma ve push token kaydını dene. Ardından preview build, en son mağaza hesapları hazır olduğunda production build al.

Bu adımlar Expo/Apple/Google hesap erişimi gerektirir. Hesap ve gerçek API alan adı bağlanmadan release build alınmamalıdır.

## CI doğrulaması — 7 Aralık 2026

PR #72 CI'da TypeScript kontrolü, 5 mobil runtime testi, Android ve iOS Expo JS export, web JS syntax kontrolü ve dependency audit başarılıdır. Bu export imzalı APK/IPA veya gerçek cihaz testi değildir. EAS project ID ve push kimlik bilgileri henüz sağlanmadı; production build için gerçek Expo/EAS proje UUID'si ve hesap erişimi gerekir.

## Yerel doğrulama — 25 Kasım 2026

TypeScript ve 4 mobil çalışma zamanı testi geçti. Android ve iOS Expo JS export başarılı; imzalı APK/IPA veya gerçek cihaz testi değildir. EAS project ID ve push kimlik bilgileri henüz sağlanmadı. Çevrimdışı/zayıf bağlantı davranışı: aktif oturumda son başarılı günlük iş listesi cihaz SecureStore alanında tenant/kullanıcı/tarih kapsamıyla saklanır, 24 saat sonra otomatik temizlenir ve bağlantı yoksa son eşitleme saatiyle salt-okunur gösterilir. Yardımcı şoför/araç/kayıtlı yer istekleri başarısız olsa bile güncel iş listesi korunur; arayüz zayıf bağlantıyı bildirir. Çevrimdışı veri değişikliği kuyruğu yoktur; yazma istekleri otomatik tekrar edilmez, böylece sunucuya ulaşmış olabilecek işlemler çift uygulanmaz. Yeni giriş, değişiklikler ve gerçek senkronizasyon sunucu bağlantısı gerektirir.
