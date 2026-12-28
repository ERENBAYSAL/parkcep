# ParkCep Web

ParkCep, çok işletmeli bir otopark yönetim sistemidir: Laravel (PHP) + MySQL arka ucu ve tarayıcı tabanlı yönetim paneli (Blade, Tailwind, Alpine.js). Portföy projesidir.

Müşterilerin kullandığı Flutter uygulaması aynı depodadır: [`mobil/`](../mobil). İkisi aynı REST API'yi (`/api/v1`) kullanır.

| Gösterge paneli | Giriş-çıkış |
|---|---|
| ![Gösterge paneli](docs/screenshots/01-gosterge.jpg) | ![Giriş-çıkış](docs/screenshots/03-giris-cikis.jpg) |
| **Park yeri planı** | **Kampanyalar** |
| ![Park yeri planı](docs/screenshots/02-otopark-plani.jpg) | ![Kampanyalar](docs/screenshots/04-kampanyalar.jpg) |

Görüntülerdeki kişi, plaka ve tutarlar örnek veridir.

## Roller

| Rol | Kapsam |
|---|---|
| **Platform yöneticisi** | Yalnızca işletme hesapları: işletme başvurularını inceler (onay, gerekçeli ret, telefon doğrulama), işletme açar/kapatır, işletme yöneticilerinin erişimini düzeltir (2FA sıfırlama, aktivasyon kodu). İşletme verisine erişemez. |
| **İşletme yöneticisi** | Kendi işletmesindeki her şey: otoparklar, park yeri planı, tarifeler, kampanyalar, abonelikler, kapanışlar ve çalışma saatleri, personel ve izinleri, raporlar, düzeltmeler, iadeler, denetim kayıtları. |
| **Personel** | Atandığı otoparklarda ve verilen izinler kapsamında: araç giriş-çıkış, QR doğrulama, ödeme kaydı, park yeri düzenleme, gelir raporu. |
| **Müşteri** | Kendi araçları, rezervasyonları, abonelikleri ve bildirimleri (mobil uygulama için; web panele giremez). |

## Özellikler

- **Çok işletmeli yapı:** işletmeler birbirinin verisine erişemez (sorgu kapsamı, servisler ve testlerle). Başka işletmenin kaydı `404` döner.
- **Güvenlik:** yöneticiler için zorunlu iki aşamalı doğrulama (TOTP + kurtarma kodları), süreli ve tek kullanımlık bağlantılar, giriş sınırlama, parola değişince diğer oturumların kapanması, değiştirilemez denetim kaydı (yöneticiye açık bir ekranla), içerik güvenlik politikası (CSP) ve diğer güvenlik başlıkları.
- **Otopark ve park yeri planı:** benzersiz kodlu yerler, görsel yerleşim planı, kapasite ve doluluk, haftalık çalışma saatleri, geçici kapanışlar (mevcut rezervasyonları sessizce iptal etmeden).
- **Rezervasyon:** geçici kilit, çakışma ve eşzamanlılık koruması, esnek veya sabit süre, QR kod, iptal sınırı, süre uzatma, gelmeme (no-show).
- **Giriş masası:** plaka yazılınca abonelik veya rezervasyon kendiliğinden bulunur; QR kod kamerayla okutulur, müşteri kodu gösteremiyorsa kimlik kontrolüyle giriş yapılır ve denetim kaydına düşer.
- **Giriş-çıkış ve ücretlendirme:** tek merkezi ücret hesaplayıcı (kuruş hassasiyeti, 24 saatlik dönem başına günlük üst limit, ücretsiz süre), değiştirilemez tarife sürümleri, ücret kilitleme, ödeme kayıtları, ödeme olmadan çıkış engeli.
- **Kampanyalar:** otoparka, güne ve en az kalış süresine göre yüzde veya tutar indirimi. Koşullar araç girerken sabitlenir; birden fazla kampanya uyarsa müşterinin yararına olan uygulanır.
- **İstenmeyen plakalar:** yönetici plakayı nedeniyle listeye ekler; araç kapıda alınmaz, rezervasyon yapamaz, abone olamaz. İçerideki aracın çıkışı engellenmez ve müşteri nedeni görmez.
- **Abonelikler:** günlük/haftalık/aylık, genel kullanım veya sabit yer; iptalde otoparkın **iade kuralına** göre (iade yok / sabit oran / kullanılmayan süre oranı) iade kaydı ve "iade yapıldı" işaretleme.
- **Tamamlanmış işlem düzeltme:** asıl kayıt hiç değişmez; gerekçeli düzeltme kaydı (saat, ücret, ödeme yöntemi) ve işaretli para defteri satırları gelir raporuna yansır.
- **Raporlar:** altı rapor, filtreler, Excel (`.xlsx`), CSV ve PDF dışa aktarma.
- **Bildirimler:** uygulama içi bildirim merkezi ve kategori bazında kapatılabilen e-posta bildirimleri.
- **Araç teslim güvenliği:** müşterinin tanımladığı teslim yetkilileri çıkışta personele gösterilir; girişte 6 haneli teslim kodu verilir ve çıkışta sorulur; giriş-çıkış için fiş.
- **İşletme başvurusu:** işletmeler kendileri kaydolur; platform yöneticisi inceleyip onaylar.
- **Geri bildirim:** işletme, personel ve müşteriden platform yöneticisine destek kayıtları.
- **Yedekleme:** her gece otomatik yedek (son 14 yedek), `park:backup` ve `park:restore` komutları.
- **Web paneli:** Blade + Tailwind + Alpine.js, açık/koyu tema.

## Henüz yok / bilinen eksikler

- Mobil uygulama yalnızca müşteriler içindir; personel web panelini kullanır.
- Gerçek ödeme, POS veya banka entegrasyonu yoktur; "kart" yalnızca kartla tahsilatın kaydıdır. İadeler de yalnızca kayıttır.
- Push bildirimi yoktur. E-postalar varsayılan olarak gönderilmez, `storage/logs/laravel.log` dosyasına yazılır (`MAIL_MAILER=log`).
- Bazı API hata mesajları sunucuda ASCII yazılmıştır; web paneli hata `code` alanına göre Türkçe metin gösterir.

## Gereksinimler

PHP 8.5+, Composer, Node.js 22+, MySQL 8+ (9.x ile denendi).

## Kurulum

```bash
git clone <depo adresi> park-yonetim
cd park-yonetim/web
composer install
npm install
cp .env.example .env
php artisan key:generate
```

MySQL'de veritabanlarını ve kısıtlı bir kullanıcıyı oluşturun (parolayı kendiniz seçin; kök kullanıcıyı uygulamada kullanmayın):

```sql
CREATE DATABASE park_yonetim CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE park_yonetim_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'park_app'@'localhost' IDENTIFIED BY '<güçlü-parola>';
GRANT ALL PRIVILEGES ON park_yonetim.* TO 'park_app'@'localhost';
GRANT ALL PRIVILEGES ON park_yonetim_test.* TO 'park_app'@'localhost';
```

`.env` içinde `DB_PASSWORD` değerini girin, sonra:

```bash
php artisan migrate
php artisan park:create-platform-admin ben@ornek.com --name="Adınız"   # parola gizli sorulur
npm run build
```

İsteğe bağlı örnek veri (yalnızca geliştirme ortamı; bir kez çalışır) ve demo hesaplar (hepsinin parolasını komut sırasında siz belirlersiniz):

```bash
php artisan park:seed-demo
php artisan park:demo-accounts
php artisan park:demo-applications   # platform yöneticisinin inceleyeceği örnek başvurular
```

Docker ile tek komutla çalıştırmak için: [docs/DOCKER.md](docs/DOCKER.md). Veritabanı şeması: [docs/DATABASE.md](docs/DATABASE.md). API: [docs/API.md](docs/API.md).

## Çalıştırma

```bash
php artisan serve          # http://localhost:8000
php artisan schedule:work  # rezervasyon hatırlatmaları, gelmeme (no-show), bildirimler, gece yedeği ve temizlik
```

Canlıda `schedule:work` yerine sunucu cron'u kullanın: `* * * * * cd /yol/park-yonetim && php artisan schedule:run >> /dev/null 2>&1`

### Canlıya alırken

`.env` içinde: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, `SESSION_SECURE_COOKIE=true`. Uygulama Nginx veya Cloudflare gibi bir vekil sunucunun arkasındaysa `TRUSTED_PROXIES` alanına onun adresini yazın; yoksa HTTPS algılanmaz ve giriş denemesi sınırı herkes için ortak işler.

### Yerelde

Tarayıcıdan **`http://localhost:8000`** adresini kullanın (oturum çerezleri `localhost` ve `127.0.0.1` için tanımlıdır). Arayüzü canlı yenilemek için `npm run dev`.

İlk girişte yöneticiler iki aşamalı doğrulamayı kurar (authenticator uygulaması). Telefon kaybında platform yöneticisi işletme yöneticisini web panelinden sıfırlar; platform yöneticisi için `php artisan park:reset-two-factor e-posta`.

## Testler

```bash
php artisan test
npm run test:js
```

Testler `park_yonetim_test` veritabanında çalışır; ad `_test` ile bitmiyorsa testler başlamadan durur. Kapsam: iş kuralları, rol × uç nokta yetki matrisi (13 rolle her rota), uçtan uca rol senaryoları, raporlar ve dışa aktarma, web sayfaları.

## Mimari

- **Katmanlar:** HTTP (controller, resource) → servis (iş kuralları) → model. Kritik kurallar tek yerde: `ReservationService`, `ParkingSessionService`, `PaymentService`, `SubscriptionService`, `SubscriptionRefundService`, `SessionCorrectionService`, `WorkingHoursService`, `Pricing\FeeCalculator`, `OccupancyService`.
- **Web ve mobil aynı API'yi kullanır** (`/api/v1`); web paneli ayrı iş mantığı içermez.
- **İşletme izolasyonu:** işletmeye bağlı modellerde global kapsam (`TenantScope`) ve oluşturma koruması; kapsam dışı kayıtlar `404`.
- **Eşzamanlılık:** rezervasyon, uzatma ve giriş işlemleri satır kilitleriyle (sabit kilit sırası) ve veritabanı benzersiz indeksleriyle korunur.
- **Para:** her yerde tam sayı kuruş. **Zaman:** veritabanında ve API'de UTC; Türkiye saati arayüzde ve çalışma saatlerinde.
- **Değiştirilemez kayıtlar:** tarife sürümleri, denetim, düzeltme ve para defteri kayıtları; park işlemleri, ödemeler, abonelikler ve kapanışlar silinmez.

## Lisans

Tüm hakları saklıdır. Kod yalnızca incelenmek üzere paylaşılmıştır; izinsiz kullanılamaz, kopyalanamaz ve dağıtılamaz. Ayrıntı: [LICENSE](../LICENSE).
