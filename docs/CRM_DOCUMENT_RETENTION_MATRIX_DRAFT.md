# CRM Belge ve Kişisel Veri Saklama Matrisi — Taslak

> **Durum:** Teknik/hukuki değerlendirme taslağıdır; veri sorumlusu, hukuk ve muhasebe onayı değildir.  
> **Tarih:** 7 Aralık 2026  
> **Kapsam:** Navira tenant CRM belge arşivi ve transfer operasyon kayıtları.

Bu taslak, PR #69 ile eklenen belge metaverisi alanlarının nasıl doldurulabileceğini gösterir. Her müşteri kendi veri sorumlusu rolünü, faaliyetini, sözleşmelerini ve tabi olduğu mevzuatı doğrulamalıdır. Aynı belge farklı bir amaçla kullanılıyorsa farklı saklama süresi gerekebilir.

## 1. Uygulama ilkeleri

1. Önce ilgili kayıt için özel mevzuatta saklama süresi olup olmadığı belirlenir. Yoksa işleme amacı, hukuki ilişki, meşru menfaatin devam ettiği süre, risk/maliyet ve olası hak taleplerinin zamanaşımı dikkate alınarak veri sorumlusu azami süre belirler.
2. Bir verinin daha sonra işe yarayabileceği düşüncesi tek başına saklama gerekçesi değildir.
3. Vergi ve ticaret mevzuatındaki süreler yalnızca ilgili mükellef/tacir ve kanuni belge kapsamına giren kayıtlar için uygulanır; her CRM alanına veya dosyasına topluca aktarılmaz.
4. Devam eden uyuşmazlık, denetim, inceleme, alacak/tazminat talebi veya resmi muhafaza kararı varsa ilgili kayıt için legal hold açılır. Hold gerekçesi ve kaldıran yetkili kaydedilir.
5. Navira şu anda otomatik CRM belge silme veya erişim logu prune işlemi çalıştırmaz. Matris onaylanıp veri sorumlusu tarafından yürürlüğe konmadan otomasyon açılmamalıdır.

## 2. Belge türü bazlı taslak

| Navira document_type | Tipik içerik | Olası amaç / dayanak incelemesi | Saklama başlangıcı için aday olay | Süre yaklaşımı / karar |
|---|---|---|---|---|
| identity / passport | Yolcu veya sürücü kimlik/pasaport kopyası | Sözleşme/transferin ifası, ilgili mevzuattan doğan açık yükümlülük olup olmadığı | İlgili transferin kapanışı veya sürücü ilişkisinin sona ermesi | Genel, herkese uygulanacak tek bir yıl sayısı belirlenmemiştir. Amaç sona erdiğinde ve hukuki yükümlülük/hold yoksa silme veya anonimleştirme değerlendirilir. Kimlik kopyası gerekmiyorsa hiç alınmamalıdır. |
| driver_license | Sürücü ehliyeti | Sürücünün uygunluğunu doğrulama ve varsa taşımacılık mevzuatı yükümlülüğü | Sürücüyle çalışma ilişkisinin sona ermesi; açık denetim/iddia varsa olay tarihi | İK/hukuk ve ilgili taşımacılık mevzuatı ile süre teyit edilmeli. Sürücü ilişkisi bitince sınırsız saklama yapılmamalı. |
| src / psychotechnical | Mesleki yeterlilik ve psikoteknik belgeleri | Sürücü/taşımacı uygunluğu ve ilgili sektörel yükümlülük | Çalışma ilişkisinin sona ermesi veya belgenin geçerlilik bitişi — hangisinin hukuken anlamlı olduğu teyit edilmeli | İlgili yönetmelik ve şirketin rolü doğrulanmadan sabit süre yazılmamalı. Geçerlilik tarihi, tek başına kişisel veri imha tarihi değildir. |
| vehicle_registration | Araç ruhsatı | Aracın operasyon için uygunluğu ve sözleşmesel/kanuni yükümlülük | Araç/tedarikçi ilişkisinin sona ermesi veya son ilgili transfer | Araç kaydı aktifken amaçla sınırlı tutulur; sonrasında hukuki talep/denetim süresi değerlendirilir. |
| insurance | Trafik/kasko/sigorta poliçesi ve hasar belgeleri | Sigorta kapsamı, hasar/ödeme ve hukuki talep yönetimi | Poliçe dönemi sonu veya hasar dosyasının kapanışı | Poliçe, hasar ve talep kayıtları ayrıştırılmalı; devam eden hasar/uyuşmazlıkta hold uygulanmalı. Kesin süre sigorta ve zamanaşımı mevzuatıyla teyit edilmeli. |
| contract | Müşteri/tedarikçi/şoför sözleşmeleri | Sözleşmenin kurulması/ifası, ticari kayıt ve olası hakların ileri sürülmesi | Sözleşmenin sona erdiği yıl sonu veya ilgili ticari yazışmanın oluştuğu yıl sonu | Tacir ve TTK 82 kapsamındaki ticari defter/belge niteliği varsa 10 yıllık muhafaza yükümlülüğü gündeme gelebilir. Her serbest metin notu/sözleşme eki otomatik olarak aynı kapsama girmez. |
| invoice | Fatura ve muhasebe dayanakları | Vergi ve muhasebe yükümlülükleri | İlgili olduğu takvim yılını izleyen takvim yılı başlangıcı (VUK 253 kapsamındaki kayıtlar için) | VUK 253 kapsamındaki defter ve belgeler için 5 yıl; aynı kayıt TTK 82 kapsamına da giriyorsa 10 yıllık ticari muhafaza yükümlülüğü ayrıca incelenir. Mükellef statüsü ve belge türü teyit edilmelidir. |
| other | Diğer dosyalar | Dosya özelinde amaç ve hukuki sebep belirlenmeden karar verilemez | Dosya/işlem özelinde | Sınıflandırma yapılana kadar unclassified kalır; otomatik silme yoktur. |

## 3. Operasyonel yolcu ve transfer verisi

- Mevcut sistemde kapalı transferler için 12 aylık anonimleştirme varsayılanı vardır. Bu süre KVKK'nın her yolcu verisi için belirlediği genel bir süre değildir.
- İşleme amacı ve veri sorumlusunun faaliyetleri doğrulanarak 12 ayın uygunluğu kararlaştırılmalıdır.
- İtiraz, şikâyet, kaza, hasar, ödeme uyuşmazlığı veya resmi inceleme varsa yalnızca ilgili kayıt ve gerekli alanlar için legal hold uygulanmalıdır.
- Mümkün olan yerlerde isim, telefon, pasaport/kimlik numarası yerine anonimleştirilmiş operasyon referansı tutulmalıdır.

## 4. Erişim ve imha kayıtları

| Kayıt sınıfı | Örnek | Taslak koruma yaklaşımı |
|---|---|---|
| destruction_record | privacy_anonymize_jobs, privacy_anonymize_driver_locations, crm_document_delete | KVKK Silme/Yok Etme/Anonimleştirme Yönetmeliği Madde 7/3 uyarınca en az 3 yıl. |
| access_event_policy_pending | CRM/finans/transfer/profil görüntüleme, platform okuma | Genel olarak 3 yıl şeklinde bir süre varsayılmamalı. Amaç, güvenlik ihtiyacı, olası uyuşmazlık ve veri sorumlusu politikası ile ayrı süre belirlenmeli. |
| operational_audit_review | Belge yükleme ve saklama metaverisi güncelleme | İşlem izinin amacı ve saklama süresi ayrıca belirlenmeli. |
| legal_hold | Resmi talep, dava, soruşturma, denetim veya hak iddiası kapsamındaki kayıt | Yetkili kişi yazılı kaldırma kararı verene kadar ilgili kapsamda silme/anonimleştirme engellenmeli; kapsam ve gerekçe belgelenmeli. |

PR #70 ile bu sınıflar teknik olarak raporlanır; otomatik prune kapalıdır. İmha kayıtlarının 3 yıl saklanması, tüm erişim kayıtlarının 3 yıl saklanması anlamına gelmez.

## 5. Navira alanlarına aktarım

- `document_type`: yukarıdaki kontrollü türlerden biri; belirsizse `unclassified`.
- `purpose`: belgeyi saklama amacı, kısa ve somut.
- `legal_basis`: uygulanabilir KVKK işleme şartı ve varsa özel mevzuat/kanun maddesi. Serbest metin alanı hukuk tarafından teyit edilmeli.
- `retention_started_on`: ilgili hukuki sürenin başladığı olayın tarihi; dosya yükleme tarihiyle otomatik aynı kabul edilmemeli.
- `retention_until`: onaylı minimum muhafaza süresinin bitiş tarihi. Bu alan dolduğunda otomatik silme yapılmaz; önce hold, diğer yükümlülükler ve yedek/işleme kopyaları incelenir.
- `legal_hold`: `null` henüz incelenmedi, `true` hold aktif, `false` yetkili tarafından hold olmadığı teyit edildi.
- `legal_hold_reason`: hold aktifse gerekçe ve mümkünse referans numarası.
- `retention_reviewed_at`: son inceleme zamanı.

## 6. Onay ve uygulama adımları

1. Her Navira müşterisinin veri sorumlusu/veri işleyen rolü ve faaliyet kapsamı teyit edilir.
2. Hukuk, muhasebe ve İK ilgili belge türlerinin kapsamını ve mevzuatını doğrular.
3. Her tür için amaç, işleme şartı, alıcı grubu, başlangıç olayı, azami süre ve hold kaldırma yetkilisi onaylanır.
4. Onaylanan matris CRM belge alanlarına girilir; raporla unclassified ve eksik alanlar kontrol edilir.
5. Ancak onaydan sonra ayrı bir değişiklikle otomatik imha tasarlanır; dry-run, hold ve denetim kaydı testleri geçmeden etkinleştirilmez.

## 7. Resmi kaynaklar

- KVKK — [Kişisel Verilerin Silinmesi, Yok Edilmesi veya Anonim Hale Getirilmesi Hakkında Yönetmelik, Madde 7 ve 11–12](https://www.kvkk.gov.tr/Icerik/5441/KISISEL-VERILERIN-SILINMESI-YOK-EDILMESI-VEYA-ANONIM-HALE-GETIRILMESI-HAKKINDA-YONETMELIK)
- KVKK — [Saklama süresinin amaç, mevzuat ve risk esas alınarak belirlenmesi](https://www.kvkk.gov.tr/Icerik/4196/Kisisel-Verilerin-Korunmasi-Kanunu-Hakkinda-Sikca-Sorulan-Sorular)
- KVKK — [Veri Sorumluları Sicili Hakkında Yönetmelik, Madde 9/4](https://www.kvkk.gov.tr/Icerik/5442/VERI-SORUMLULARI-SICILI-HAKKINDA-YONETMELIK)
- Gelir İdaresi Başkanlığı — [VUK Madde 253](https://gib.gov.tr/mevzuat/kanun/434/madde/7153)
- Adalet Bakanlığı UYAP Mevzuat — [TTK 82. madde içeriği](https://mevzuat.adalet.gov.tr/ictihat/1201875600)

Bu taslak hukuki görüş değildir. Müşteri statüsü, belge içeriği ve somut işleme amacı değiştikçe saklama kararı da değişebilir.
