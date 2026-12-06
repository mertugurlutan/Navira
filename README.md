# Navira

Transfer operasyonlarını tek bir platformda yönetmek için geliştirilen çok parçalı bir yazılım projesi. Firma ekiplerinin transfer kayıtlarını, şoför ve araç atamalarını, operasyon akışını ve raporlamayı web ve mobil uygulamalar üzerinden yönetmesini hedefler.

> **Proje durumu:** Geliştirme aşamasındadır; canlı üretim ortamına alınmış değildir. Ürün adı ve görsel kimlik çalışmaları ayrıca netleştirilmektedir. Bu README teknik proje rehberidir; nihai marka tanıtımı değildir.

## Proje bileşenleri

| Dizin | Sorumluluk |
| --- | --- |
| `backend/` | Laravel 12 API, kimlik doğrulama, firma (tenant) veritabanları ve yönetim komutları |
| `web/` | Operasyon ve yönetim web arayüzü |
| `mobile/` | Expo / React Native ile iOS ve Android uygulaması |
| `marketing-site/` | Uygulamadan ayrı tanıtım sitesi |
| `deploy/` | Üretim ortamı, servis ve dağıtım yapılandırmaları |
| `scripts/` | Yedekleme, geri yükleme, dağıtım ve kontrol betikleri |
| `docs/` | Teknik kararlar ve geliştirme notları |

## Öne çıkan kapsam

- Firma bazlı (multi-tenant) veri ayrımı.
- Transfer oluşturma, düzenleme, durum takibi ve şoför/araç atama.
- Şoför mobil akışı ve konum bildirimi.
- Kullanıcı, şoför ve araç yönetimi.
- Yönetim ve operasyon raporları ile finans/araç gideri alanları.
- API token yönetimi, işlem güvenliği ve denetim kayıtları.
- KVKK kapsamında operasyonel yolcu verilerinin saklama süresi ve anonimleştirme akışı.
- Veritabanı yedekleme, geri yükleme ve üretim hazırlık kontrolleri.

Özelliklerin kapsamı ve entegrasyon sınırları geliştikçe değişebilir; ayrıntılar ilgili kaynak kod ve dokümanlarda tutulur.

## Teknoloji

- **Backend:** PHP 8.2+, Laravel 12, Laravel Sanctum, `stancl/tenancy`
- **Veritabanı:** MariaDB (merkezi veritabanı ve firma başına ayrı veritabanı); testlerde SQLite
- **Mobil:** Expo, React Native, TypeScript
- **Web:** HTML, CSS ve JavaScript tabanlı uygulama
- **CI:** GitHub Actions

## Mimari özeti

Merkezi veritabanı firma (tenant) kayıtlarını ve merkezi altyapı verilerini tutar. Her firmanın operasyonel kullanıcı, şoför, araç, transfer ve token verileri kendi tenant veritabanında saklanır. Web ve mobil istemciler veritabanına doğrudan bağlanmaz; backend API üzerinden işlem yapar.

Tanıtım sitesi, web uygulaması, mobil uygulama ve backend ayrı bileşenlerdir. Yayın adresleri ve dağıtım adımları henüz kesinleşmediğinden canlı ortam adresi bu belgede tanımlanmamıştır.

## Yerel geliştirme

Ön koşullar ve ayrıntılı kurulum adımları için **[KURULUM.md](KURULUM.md)** dosyasını izleyin. Kurulum belgesi mevcut yerel XAMPP/MariaDB geliştirme düzenini, merkezi ve tenant migration'larını, demo verisini, scheduler, queue, yedekleme ve smoke test adımlarını açıklar.

Kısaca:

1. PHP 8.2+, Composer, Node.js/npm ve yerel MariaDB ortamını hazırlayın.
2. `backend/` içindeki bağımlılıkları ve ortam değişkenlerini kurun.
3. Merkezi veritabanını oluşturup proje kurulum belgesindeki migration adımlarını uygulayın.
4. Backend'i yerel geliştirme sunucusunda başlatın.
5. Web ve mobil istemcileri kendi dizinlerindeki yapılandırmaya göre çalıştırın.

> Komutlar, ortam değişkenleri ve XAMPP'a özgü yollar için README yerine [KURULUM.md](KURULUM.md) esas alınmalıdır. Gerçek parolalar, API anahtarları veya `.env` dosyaları Git'e eklenmemelidir.

## Testler

Backend testleri:

```bash
cd backend
php artisan test
```

Mobil test ve tip kontrolü:

```bash
cd mobile
npm test
npm run typecheck
```

Web ve dağıtım betiklerine ilişkin ek kontroller için ilgili `tests/`, `scripts/` ve GitHub Actions iş akışlarına bakın. CI üzerinde backend SQLite/MariaDB testleri ile yedekleme ve geri yükleme betiklerinin kontrolleri çalıştırılır.

## Önemli belgeler

- [Kurulum ve yerel geliştirme](KURULUM.md)
- [Güncel proje durumu ve teknik takip](docs/PROJECT_STATUS.md)
- [KVKK veri envanteri ve saklama/imha değerlendirmesi](docs/DATA_RETENTION_AUDIT.md)
- [Proje raporu — 7 Aralık 2026](docs/PROJECT_REPORT_2026-12-07.md)
- [Güncel çalışma notları ve tarihçe](YAPILACAKLAR.md)
- [Yayın paketleri ve bileşen kapsamı](YAYIN_PAKETLERI.md)
- [Üretim kontrol listesi](deploy/PRODUCTION_CHECKLIST.md)
- [Mobil yayın kontrol listesi](mobile/RELEASE_CHECKLIST.md)
- [Backend entegrasyon notları](backend/INTEGRATIONS.md)

## Güvenlik ve veri

- Hassas kişisel alanlar uygulama katmanında şifrelenir; kişisel veri içeren okuma ve dışa aktarma işlemlerinin önemli bölümü metaveri bazlı denetim kayıtları üretir. Güncel kapsam ve kalan riskler [proje raporunda](docs/PROJECT_REPORT_2026-12-07.md) açıklanmıştır.

- Gerçek ortam sırları yalnızca sunucu/yerel ortam değişkenlerinde tutulmalıdır.
- Üretimde `APP_DEBUG=false`, HTTPS ve en az yetki prensibine uygun ayrı veritabanı hesapları kullanılmalıdır.
- Yedekler uygulama sunucusundan ayrı bir konumda tutulmalı ve geri yükleme düzenli olarak test edilmelidir.
- Yolcu kişisel verilerinin saklanması ve anonimleştirilmesi tenant ayarları ve geçerli yasal yükümlülükler doğrultusunda ele alınmalıdır. Bu teknik özet hukuki danışmanlık yerine geçmez.

## Katkı ve değişiklik akışı

- Geliştirmeler ayrı branch'lerde yapılır ve Pull Request üzerinden `main` dalına önerilir.
- PR kontrolleri tamamlanmadan `main` dalına birleştirme yapılmaz.
- Test sonuçları ve değişiklik kapsamı PR açıklamasında belirtilir.
- `main` dalına yalnızca korumalı PR akışı ve zorunlu CI kontrolleri başarılı olduktan sonra merge yapılır.

---

Bu dosya projenin başlangıç noktasıdır. Kurulum, dağıtım ve özellik detaylarında yukarıdaki yaşayan teknik belgeler esas alınmalıdır.