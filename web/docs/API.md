# API

> Bu dosya `php artisan park:api-docs` ile rota listesinden üretilir; elle düzenlemeyin.

Bütün adresler `/api/v1` ile başlar. İstek ve yanıtlar JSON'dur (`Accept: application/json`).

- **Kimlik:** mobil uygulama `Authorization: Bearer <belirteç>` gönderir; web paneli oturum çerezi ve CSRF kullanır.
- **Zaman:** UTC (ISO 8601). **Para:** tam sayı kuruş (`*_kurus`); gösterim için `*_formatted`.
- **Hatalar:** `message`, duruma göre `code` ve alan hataları için `errors`. Başka işletmenin veya müşterinin kaydı `404` döner.

| Kod | Anlamı |
|---|---|
| 401 | Giriş yapılmamış veya oturum bitmiş |
| 403 | Yetki yok |
| 404 | Kayıt yok veya size ait değil |
| 409 | İş kuralı engeli (ör. yer dolu, araç zaten içeride) |
| 422 | Gönderilen bilgi geçersiz |
| 429 | Çok fazla istek |

## Kayıt, giriş ve parola

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| POST | `/auth/register` | herkes | Müşteri kaydı. |
| POST | `/auth/register-business` | herkes | İşletme başvurusu; platform yöneticisi onaylayana kadar giriş yapılamaz. |
| POST | `/auth/login` | herkes | Giriş. Müşteri ve personele belirteç, yöneticilere kısa ömürlü doğrulama belirteci döner. |
| POST | `/auth/activate` | herkes | Yönetici veya personel hesabını kodla etkinleştirir ve parolasını belirler. |
| POST | `/auth/mfa/setup` | doğrulama belirteci | İki aşamalı doğrulama kurulumunu başlatır (doğrulama belirteciyle). |
| POST | `/auth/mfa/confirm` | doğrulama belirteci | Kurulumu ilk kodla tamamlar; kurtarma kodlarını döndürür. |
| POST | `/auth/mfa/verify` | doğrulama belirteci | Doğrulama veya kurtarma koduyla girişi tamamlar. |
| POST | `/auth/email/verify` | herkes | E-posta adresini bağlantıdaki kodla doğrular. |
| POST | `/auth/email/resend` | giriş yapmış herkes | Doğrulama e-postasını yeniden gönderir. |
| POST | `/auth/password/forgot` | herkes | Parola sıfırlama bağlantısı ister. Hesabın var olup olmadığı yanıttan anlaşılmaz. |
| POST | `/auth/password/reset` | herkes | Bağlantıdaki kodla yeni parola belirler; bütün oturumlar kapanır. |
| GET | `/auth/me` | giriş yapmış herkes | Oturumdaki kullanıcı. |
| POST | `/auth/logout` | giriş yapmış herkes | Kullanılan belirteci iptal eder. |

## Hesap

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| PATCH | `/account/profile` | giriş yapmış herkes | Ad ve e-posta günceller. |
| GET | `/account/sessions` | giriş yapmış herkes | Açık mobil ve web oturumları. |
| DELETE | `/account/sessions/{key}` | giriş yapmış herkes | Bir oturumu kapatır. |
| POST | `/account/sessions/revoke-others` | giriş yapmış herkes | Kullanılan dışındaki bütün oturumları kapatır. |
| POST | `/auth/password/change` | giriş yapmış herkes | Parola değiştirir; diğer oturumlar kapanır. |
| POST | `/auth/two-factor/recovery-codes` | giriş yapmış herkes | Kurtarma kodlarını yeniler. |
| POST | `/account/delete` | müşteri | Müşteri hesabını siler (kişisel bilgiler anonimleştirilir). |
| GET | `/notification-preferences` | giriş yapmış herkes | E-posta bildirim tercihleri. |
| PUT | `/notification-preferences` | giriş yapmış herkes | E-posta bildirim tercihlerini kaydeder. |

## Bildirimler ve geri bildirim

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| GET | `/notifications` | giriş yapmış herkes | Kullanıcının bildirimleri. |
| GET | `/notifications/unread-count` | giriş yapmış herkes | Okunmamış bildirim sayısı. |
| POST | `/notifications/{notification}/read` | giriş yapmış herkes | Bildirimi okundu sayar. |
| POST | `/notifications/read-all` | giriş yapmış herkes | Bütün bildirimleri okundu sayar. |
| GET | `/feedback` | işletme yöneticisi, personel, müşteri | Kullanıcının geri bildirimleri. |
| POST | `/feedback` | işletme yöneticisi, personel, müşteri | Yeni geri bildirim. |
| GET | `/feedback/{ticket}` | işletme yöneticisi, personel, müşteri | Geri bildirim ve mesajları. |
| POST | `/feedback/{ticket}/messages` | işletme yöneticisi, personel, müşteri | Geri bildirime yanıt yazar. |

## Müşteri

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| GET | `/vehicles` | müşteri | Müşterinin araçları. |
| POST | `/vehicles` | müşteri | Araç ekler. |
| PATCH | `/vehicles/{vehicle}` | müşteri | Marka, model ve rengi günceller (plaka değişmez). |
| DELETE | `/vehicles/{vehicle}` | müşteri | Aracı siler; rezervasyonu veya aboneliği sürüyorsa silinmez. |
| GET | `/lots` | müşteri | Otopark arama: çalışma saatleri, tarife ve kampanyalar. |
| GET | `/lots/{parkingLot}/availability` | müşteri | Seçilen saat aralığında yerlerin durumu ve tahmini ücret. |
| POST | `/reservations/holds` | müşteri (e-postası doğrulanmış) | Yeri 5 dakikalığına ayırır. |
| POST | `/reservations/{reservation}/confirm` | müşteri (e-postası doğrulanmış) | Ayrılan yeri onaylar; QR kodu üretilir. |
| POST | `/reservations/{reservation}/extend` | müşteri (e-postası doğrulanmış) | Rezervasyon süresini uzatır. |
| POST | `/reservations/{reservation}/cancel` | müşteri | Rezervasyonu iptal eder. |
| GET | `/reservations` | müşteri | Müşterinin rezervasyonları. |
| GET | `/reservations/{reservation}` | müşteri | Rezervasyon ayrıntısı ve QR kodu. |
| GET | `/subscriptions` | müşteri | Müşterinin abonelikleri. |
| GET | `/subscriptions/{subscription}` | müşteri | Abonelik ayrıntısı. |
| GET | `/authorized-pickups` | müşteri | Aracı teslim alabilecek kişiler. |
| POST | `/authorized-pickups` | müşteri | Teslim yetkilisi ekler. |
| DELETE | `/authorized-pickups/{pickup}` | müşteri | Teslim yetkisini kaldırır. |

## Giriş-çıkış ve ödeme

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| POST | `/parking-lots/{parkingLot}/qr/verify` | işletme yöneticisi, personel | QR kodunu doğrular (QR veya giriş-çıkış izni). |
| GET | `/parking-lots/{parkingLot}/reservations/lookup` | işletme yöneticisi, personel | Plakanın rezervasyonunu bulur (QR veya giriş-çıkış izni). |
| GET | `/parking-lots/{parkingLot}/subscriptions/lookup` | işletme yöneticisi, personel | Plakanın geçerli aboneliğini bulur (giriş-çıkış izni). |
| GET | `/parking-lots/{parkingLot}/walk-in/spots` | işletme yöneticisi, personel | Şu an seçilebilecek yerler (giriş-çıkış izni). |
| POST | `/parking-lots/{parkingLot}/entries` | işletme yöneticisi, personel | Araç girişi: QR, rezervasyon, abonelik veya rezervasyonsuz (giriş-çıkış izni). |
| GET | `/parking-lots/{parkingLot}/sessions` | işletme yöneticisi, personel | İçerideki ve çıkış yapmış araçlar (giriş-çıkış veya ödeme izni). |
| GET | `/parking-lots/{parkingLot}/sessions/{session}` | işletme yöneticisi, personel | Park işlemi ayrıntısı (giriş-çıkış veya ödeme izni). |
| POST | `/parking-lots/{parkingLot}/sessions/{session}/checkout` | işletme yöneticisi, personel | Ücreti hesaplar ve 15 dakika sabitler (giriş-çıkış izni). |
| POST | `/parking-lots/{parkingLot}/sessions/{session}/exit` | işletme yöneticisi, personel | Çıkışı tamamlar; teslim kodu veya teslim alan bilgisi gerekir (giriş-çıkış izni). |
| GET | `/parking-lots/{parkingLot}/sessions/{session}/authorized-pickups` | işletme yöneticisi, personel | Rezervasyon veya abonelik sahibinin teslim yetkilileri (giriş-çıkış izni). |
| GET | `/parking-lots/{parkingLot}/sessions/{session}/receipt` | işletme yöneticisi, personel | Giriş veya çıkış fişi (giriş-çıkış veya ödeme izni). |
| GET | `/parking-lots/{parkingLot}/sessions/{session}/payments` | işletme yöneticisi, personel | İşlemin ödeme kayıtları (giriş-çıkış veya ödeme izni). |
| POST | `/parking-lots/{parkingLot}/sessions/{session}/payments` | işletme yöneticisi, personel | Ödeme kaydı ekler (ödeme izni). |
| PATCH | `/parking-lots/{parkingLot}/payments/{payment}` | işletme yöneticisi, personel | Bekleyen ödemenin yöntemini değiştirir (ödeme izni). |
| POST | `/parking-lots/{parkingLot}/payments/{payment}/mark-paid` | işletme yöneticisi, personel | Bekleyen ödemeyi alındı sayar (ödeme izni). |
| POST | `/parking-lots/{parkingLot}/payments/{payment}/cancel` | işletme yöneticisi, personel | Ödeme kaydını iptal eder; alınmış ödemeyi yalnızca yönetici iptal eder (ödeme izni). |
| GET | `/parking-lots/{parkingLot}/sessions/{session}/corrections` | işletme yöneticisi, personel | İşlemin düzeltme kayıtları (giriş-çıkış veya ödeme izni). |
| POST | `/parking-lots/{parkingLot}/sessions/{session}/corrections` | işletme yöneticisi, personel | Tamamlanmış işleme gerekçeli düzeltme ekler (yalnızca yönetici). |
| GET | `/parking-lots/{parkingLot}/corrections/summary` | işletme yöneticisi, personel | Düzeltilmiş işlemlerin özeti (giriş-çıkış veya ödeme izni). |

## Otopark ve park yerleri

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| GET | `/parking-lots` | işletme yöneticisi, personel | Kullanıcının erişebildiği otoparklar. |
| POST | `/parking-lots` | işletme yöneticisi | Otopark ekler. |
| GET | `/parking-lots/{parkingLot}` | işletme yöneticisi, personel | Otopark ayrıntısı ve ayarları. |
| PATCH | `/parking-lots/{parkingLot}` | işletme yöneticisi | Otopark bilgilerini günceller. |
| GET | `/parking-lots/{parkingLot}/capacity` | işletme yöneticisi, personel | Boş, dolu, rezerve ve hizmet dışı sayıları. |
| GET | `/parking-lots/{parkingLot}/plan` | işletme yöneticisi, personel | Yerleşim planı. |
| GET | `/parking-lots/{parkingLot}/spots` | işletme yöneticisi, personel | Park yerleri. |
| POST | `/parking-lots/{parkingLot}/spots` | işletme yöneticisi, personel | Park yeri ekler (yer düzenleme izni). |
| POST | `/parking-lots/{parkingLot}/spots/bulk` | işletme yöneticisi, personel | Bir sıra halinde toplu yer ekler (yer düzenleme izni). |
| POST | `/parking-lots/{parkingLot}/spots/import` | işletme yöneticisi, personel | CSV metninden toplu yer ekler (yer düzenleme izni). |
| PATCH | `/parking-lots/{parkingLot}/spots/{spot}` | işletme yöneticisi, personel | Yerin kodunu, konumunu veya durumunu değiştirir (yer düzenleme izni). |
| DELETE | `/parking-lots/{parkingLot}/spots/{spot}` | işletme yöneticisi, personel | Hiç kullanılmamış yeri siler (yer düzenleme izni). |
| PATCH | `/parking-lots/{parkingLot}/working-hours` | işletme yöneticisi | Haftalık çalışma saatleri. |
| GET | `/parking-lots/{parkingLot}/closures` | işletme yöneticisi | Geçici kapanışlar. |
| POST | `/parking-lots/{parkingLot}/closures` | işletme yöneticisi | Geçici kapanış ekler. |
| DELETE | `/parking-lots/{parkingLot}/closures/{closure}` | işletme yöneticisi | Kapanışı iptal eder. |
| PATCH | `/parking-lots/{parkingLot}/reservation-settings` | işletme yöneticisi | Rezervasyon kuralları. |
| PATCH | `/parking-lots/{parkingLot}/walk-in-settings` | işletme yöneticisi | Rezervasyonsuz araç kabulü. |
| PATCH | `/parking-lots/{parkingLot}/subscription-settings` | işletme yöneticisi | Abonelik modeli (genel veya sabit yer). |
| PATCH | `/parking-lots/{parkingLot}/refund-settings` | işletme yöneticisi | Abonelik iade kuralı. |
| PATCH | `/parking-lots/{parkingLot}/handover-settings` | işletme yöneticisi | Teslim kodu zorunluluğu. |

## Rezervasyon, tarife, abonelik ve kampanya yönetimi

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| GET | `/parking-lots/{parkingLot}/reservations` | işletme yöneticisi, personel | Otoparkın rezervasyonları. |
| POST | `/parking-lots/{parkingLot}/reservations/{reservation}/extend` | işletme yöneticisi, personel | Müşteri adına süre uzatır (giriş-çıkış izni). |
| POST | `/parking-lots/{parkingLot}/reservations/{reservation}/cancel` | işletme yöneticisi | Rezervasyonu işletme adına iptal eder. |
| GET | `/parking-lots/{parkingLot}/tariffs` | işletme yöneticisi, personel | Tarife sürümleri. |
| POST | `/parking-lots/{parkingLot}/tariffs` | işletme yöneticisi | Yeni tarife sürümü ekler. |
| GET | `/parking-lots/{parkingLot}/tariffs/current` | işletme yöneticisi, personel | Geçerli tarife. |
| GET | `/parking-lots/{parkingLot}/fee-preview` | işletme yöneticisi, personel | Verilen süre için ücret önizlemesi. |
| GET | `/parking-lots/{parkingLot}/subscriptions` | işletme yöneticisi | Abonelikler. |
| POST | `/parking-lots/{parkingLot}/subscriptions` | işletme yöneticisi | Abonelik satar. |
| POST | `/parking-lots/{parkingLot}/subscriptions/{subscription}/cancel` | işletme yöneticisi | Aboneliği iptal eder; iade kaydı kurala göre oluşur. |
| GET | `/parking-lots/{parkingLot}/subscriptions/{subscription}/refund-preview` | işletme yöneticisi | İptal edilirse iade edilecek tutar. |
| GET | `/parking-lots/{parkingLot}/refunds` | işletme yöneticisi | İade kayıtları. |
| POST | `/parking-lots/{parkingLot}/refunds/{refund}/complete` | işletme yöneticisi | İadeyi yapıldı sayar. |
| GET | `/campaigns` | işletme yöneticisi | Kampanyalar. |
| POST | `/campaigns` | işletme yöneticisi | Kampanya ekler. |
| PUT | `/campaigns/{campaign}` | işletme yöneticisi | Kampanyayı günceller. |
| PATCH | `/campaigns/{campaign}/status` | işletme yöneticisi | Kampanyayı durdurur veya sürdürür. |
| DELETE | `/campaigns/{campaign}` | işletme yöneticisi | Hiç kullanılmamış kampanyayı siler. |
| GET | `/blocked-plates` | işletme yöneticisi | İstenmeyen plakalar (`q` ile arama). |
| POST | `/blocked-plates` | işletme yöneticisi | Plakayı nedeniyle listeye ekler; süren işlemlerini `open` alanında bildirir. |
| DELETE | `/blocked-plates/{blockedPlate}` | işletme yöneticisi | Plakayı listeden çıkarır. |
| GET | `/parking-lots/{parkingLot}/blocked-plates/lookup` | işletme yöneticisi, personel | Kapıda istenmeyen plaka sorgusu (giriş-çıkış izni). |

## Personel, raporlar ve denetim

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| GET | `/dashboard` | işletme yöneticisi, personel | Gösterge paneli özetleri. |
| GET | `/staff` | işletme yöneticisi | Personel listesi. |
| POST | `/staff` | işletme yöneticisi | Personel ekler; aktivasyon kodu döner. |
| PATCH | `/staff/{staff}` | işletme yöneticisi | Personelin izinlerini, otoparklarını veya durumunu değiştirir. |
| POST | `/staff/{staff}/activation` | işletme yöneticisi | Aktivasyon kodunu yeniler. |
| GET | `/reports` | işletme yöneticisi, personel | Kullanıcının görebildiği raporlar. |
| GET | `/reports/{report}` | işletme yöneticisi, personel | Rapor verisi (rapora göre değişen izin). |
| GET | `/reports/{report}/export` | işletme yöneticisi, personel | Raporu Excel, CSV veya PDF olarak indirir (rapora göre değişen izin). |
| GET | `/audit-logs` | işletme yöneticisi | İşletmenin denetim kayıtları. |
| GET | `/audit-logs/filters` | işletme yöneticisi | Denetim kaydı süzgeç seçenekleri. |

## Platform yönetimi

| Metot | Yol | Kim | Açıklama |
|---|---|---|---|
| GET | `/platform/overview` | platform yöneticisi | Platform özeti. |
| GET | `/platform/activity` | platform yöneticisi | Platform düzeyindeki son işlemler. |
| GET | `/platform/system-log` | platform yöneticisi | Uygulama hata günlüğü (parola ve belirteçler maskelenir). |
| GET | `/platform/applications` | platform yöneticisi | İşletme başvuruları. |
| GET | `/platform/businesses` | platform yöneticisi | İşletmeler. |
| POST | `/platform/businesses` | platform yöneticisi | İşletme ve yöneticisini oluşturur. |
| PATCH | `/platform/businesses/{business}/status` | platform yöneticisi | İşletmeyi onaylar, reddeder, açar veya kapatır. |
| PATCH | `/platform/businesses/{business}/phone-verification` | platform yöneticisi | Başvuru telefonunu doğrulandı veya doğrulanmadı sayar. |
| GET | `/platform/businesses/{business}/summary` | platform yöneticisi | İşletme özeti. |
| GET | `/platform/businesses/{business}/admins` | platform yöneticisi | İşletmenin yöneticileri. |
| POST | `/platform/businesses/{business}/admins/{admin}/reset-two-factor` | platform yöneticisi | Yöneticinin iki aşamalı doğrulamasını sıfırlar. |
| POST | `/platform/businesses/{business}/admins/{admin}/activation` | platform yöneticisi | Yöneticinin aktivasyon kodunu yeniler. |
| GET | `/platform/feedback` | platform yöneticisi | Gelen geri bildirimler. |
| GET | `/platform/feedback/summary` | platform yöneticisi | Geri bildirim sayıları. |
| GET | `/platform/feedback/{ticket}` | platform yöneticisi | Geri bildirim ayrıntısı. |
| PATCH | `/platform/feedback/{ticket}` | platform yöneticisi | Durum ve önceliği değiştirir. |
| POST | `/platform/feedback/{ticket}/messages` | platform yöneticisi | Yanıt veya iç not yazar. |
