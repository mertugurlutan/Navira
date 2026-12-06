# Entegrasyonlar

Yeni şema için merkezi ve tüm firma veritabanlarında migration çalıştır: `php artisan db:migrate-all` (üretim deploy'u `scripts/deploy.sh` bunu otomatik yapar).

## Dış sistemlerden transfer alma

Firma yöneticisi operasyon panelinde **Entegrasyonlar** menüsünden her dış sistem için ayrı anahtar üretir. Anahtar oluşturulduktan sonra yalnızca bir kez gösterilir; uygulama veritabanında düz metin değil SHA-256 özeti saklanır. Anahtar varsayılan olarak oluşturulduktan 365 gün sonra sona erer; API üzerinden `expires_in_days` alanıyla 30–365 gün arasında süre belirlenebilir. Süre dolduğunda anahtar otomatik olarak reddedilir. Operasyon paneli bitiş tarihini gösterir. Yenileme için yeni anahtar oluşturup dış sistemi güncelledikten sonra eski anahtarı iptal edin. Anahtar iptali anında geçerliliğini kaldırır. Mevcut anahtarların bitiş tarihi migration sırasında oluşturulma tarihinden itibaren 365 gün olarak atanır.

İstek:

```http
POST /api/v1/integrations/jobs
Authorization: Bearer ati_<firma-anahtarı>
Idempotency-Key: <dış-sistemde-değişmeyen-rezervasyon-kimliği>
Content-Type: application/json
```

Gerekli JSON alanları: `pickup_address`, `pickup_lat`, `pickup_lng`, `dropoff_address`, `dropoff_lat`, `dropoff_lng`, `pickup_at`, `deadline_at`, `customer_name`. Saatler saat dilimi bilgisi içeren ISO 8601 biçiminde olmalıdır. `customer_phone`, `pax_count`, `luggage_count`, `flight_no`, `notes`, `price` ve `external_id` isteğe bağlıdır. Aynı `Idempotency-Key` ve aynı içerikle yinelenen istekte yeni iş açılmaz; ilk iş kaydı döner. Aynı anahtar farklı içerikle kullanılırsa `409 idempotency_key_conflict` yanıtı alınır. Farklı entegrasyon anahtarları aynı `Idempotency-Key` değerini bağımsız kullanabilir; her anahtarın idempotency alanı birbirinden ayrıdır. Önceki sürümde oluşturulmuş ve hangi entegrasyon anahtarına ait olduğu kaydedilmemiş idempotency kayıtları migration sırasında korunur ancak yeni token kapsamındaki tekrar kontrolüne dahil edilmez.

## İmzalı entegrasyon API v2 (önerilen)

Yeni entegrasyonlarda imzalı uç noktayı kullanın: `POST /api/v1/integrations/v2/jobs`. Mevcut v1 uç noktası geriye uyumluluk için çalışmaya devam eder; v1'e ait mevcut anahtarlar imza sırrı içermez ve v2'de kullanılamaz. Firma yöneticisi v2 kullanacak her entegrasyon için yeni bir anahtar oluşturmalıdır.

Anahtar oluşturma yanıtındaki `token` ve `signature_secret` yalnızca bir kez gösterilir. İkisini de güvenli bir secret manager'da saklayın; imza sırrı daha sonra panelden tekrar görüntülenemez. Veritabanında imza sırrı Laravel şifrelemesiyle şifreli tutulur.

Her v2 isteğinde şu başlıklar zorunludur:

- `Authorization: Bearer ati_...`
- `X-Integration-Timestamp: <10 haneli Unix zamanı>`
- `X-Integration-Signature: <küçük harfli 64 karakter hex HMAC-SHA256>`
- `Idempotency-Key: <1–128 karakter>`
- `Content-Type: application/json`

İmza, aşağıdaki satırların aralarına tek bir newline (\\n) konularak birleştirilmesiyle oluşturulan UTF-8 metnin HMAC-SHA256 özetidir:

1. HTTP metodu (`POST`)
2. Tam path (`/api/v1/integrations/v2/jobs`; query string dahil değildir)
3. Unix timestamp başlığı
4. Idempotency-Key başlığı
5. Gönderilen JSON'un **aynen aynı raw body** içeriği

Örnek PHP:

```php
$canonical = implode("\\n", [
    'POST',
    '/api/v1/integrations/v2/jobs',
    $timestamp,
    $idempotencyKey,
    $rawJsonBody,
]);
$signature = hash_hmac('sha256', $canonical, $signatureSecret);
```

Sunucu saatiyle istemci saati arasındaki fark en fazla 5 dakika olabilir. JSON'u imzaladıktan sonra yeniden encode etmeyin veya body üzerinde boşluk/alan sırası değişikliği yapmayın; imzalanan byte dizisi gönderilen body ile birebir aynı olmalıdır. Aynı anahtar ve aynı body tekrar gönderilirse önceki iş döner; aynı anahtar farklı body ile kullanılırsa `409 idempotency_key_conflict` döner. İmza sırrı kaybolur veya açığa çıkarsa eski entegrasyon anahtarını iptal edip yenisini oluşturun.

Laravel `APP_KEY` değişiminde mevcut şifreli imza sırlarının okunabilmesi için eski anahtarı `APP_PREVIOUS_KEYS` içinde tutun; eski anahtarı kaldırmadan önce ilgili şifreli değerleri kontrollü biçimde yeniden şifreleyin veya entegrasyon anahtarlarını yenileyin.

## Twilio SMS / WhatsApp

Sunucu `.env` dosyasında şu değerleri ayarla:

```dotenv
TWILIO_ACCOUNT_SID=AC...
TWILIO_AUTH_TOKEN=...
TWILIO_SMS_FROM=+1...
TWILIO_WHATSAPP_FROM=whatsapp:+1...
TWILIO_WHATSAPP_CONTENT_SID=HX...
```

SMS için ilk üç değişken yeterlidir. WhatsApp için onaylı bir Twilio Content Template ve `ContentSid` gerekir. Şablon üç değişken kullanır: `{{1}}` müşteri adı, `{{2}}` transfer kodu, `{{3}}` durum. Firma iş kaydında müşteri iznini ve SMS/WhatsApp kanalını seçmedikçe gönderim yapılmaz. Telefon E.164 biçiminde olmalıdır (ör. `+905551112233`). Kuyruk işçisi çalışır durumda olmalıdır. `QUEUE_CONNECTION=sync` yerel geliştirmede anında çalıştırır; gerçek mesaj gönderebilmek için geçerli Twilio kimlik bilgileri ve Twilio hesabında etkin gönderici gerekir.

## U-ETDS

Operasyon ekranındaki iş düzenleme penceresi U-ETDS durumunu, referans numarasını ve notu elle izleyebilir. Bu kayıt U-ETDS'ye veri göndermez. Canlı servis entegrasyonuna geçmek için firma erişimi, güncel servis kimlik bilgileri/IP yetkilendirmesi ve mevzuatın gerektirdiği yolcu manifesti alanları gerekir. Bu bilgiler hazır olduğunda SOAP istemcisi ve gerçek gönderim akışı ayrıca tamamlanmalıdır.
