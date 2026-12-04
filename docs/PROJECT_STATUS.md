# Navira — Proje Durumu ve Teknik Takip

> Son güncelleme: 2026-12-04  
> Repository: `mertugurlutan/Navira`  
> NAV-001 PR: [#1 — NAV-001](https://github.com/mertugurlutan/Navira/pull/1) (merged)  
> NAV-002 PR: [#2 — NAV-002](https://github.com/mertugurlutan/Navira/pull/2) (merged)  
> NAV-003 PR: [#3 — NAV-003](https://github.com/mertugurlutan/Navira/pull/3) (merged)

Bu belge GitHub üzerinde yapılan değişiklikleri, test doğrulamalarını ve açık işleri takip eder. NAV-001, NAV-002 ve NAV-003 düzeltmeleri `main` dalına merge edilmiştir.

## Genel durum

| Başlık | Durum |
|---|---|
| NAV-001 — Şoför atama/pasifleştirme yarışı | Tamamlandı, PR #1 merged |
| NAV-002 — Entegrasyon idempotency kapsamı | Tamamlandı, PR #2 merged |
| NAV-003 — İş geçmişinde kişisel veri anonimleştirme | Tamamlandı, PR #3 merged |
| SQLite ve MariaDB CI altyapısı | Aktif |

## NAV-001 — Şoför atama ve pasifleştirme yarış koşulu

**Durum: Tamamlandı; PR #1 squash merge edildi.**

Atama ve pasifleştirme akışlarında tutarlı satır kilidi sırası uygulandı: önce driver, sonra user. Açık iş kontrolü transaction içine taşındı; pasifleştirme sırasında token'lar iptal edildi, sürücü vardiyası `off_shift` yapıldı ve araç ilişkisi temizlendi. Atama akışı sürücünün ve aracın uygunluğunu kilit altında tekrar doğrular.

Doğrulama:
- SQLite: 102 geçti, 1 atlandı; 585 assertion.
- MariaDB 11.4: 103 geçti; 587 assertion.
- MariaDB gerçek satır kilidi entegrasyon testi başarılı.
- [PR #1](https://github.com/mertugurlutan/Navira/pull/1)

Endpoint seviyesinde iki ayrı HTTP isteğiyle uçtan uca eşzamanlılık testi ayrıca eklenmedi; bu sonraki test kapsamı iyileştirmesidir.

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

## Yayın öncesi / operasyonel işler

Proje henüz canlıya alınmadığı için aşağıdaki işler açık kalmaktadır:
- [ ] Alan adı seçimi (`navira.app` veya `navira.com`)
- [ ] Hosting, DNS ve SSL yapılandırması
- [ ] Canlı ortam API ve entegrasyon testleri
- [ ] Canlı veritabanı yedekleme, geri yükleme ve izleme kontrolleri

---

Kod değişikliği, CI doğrulaması ve ana dala merge edilmesi birbirinden ayrı aşamalar olarak izlenir. PR onayı olmadan `main` dalına değişiklik yapılmaz.
