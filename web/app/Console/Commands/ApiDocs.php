<?php

namespace App\Console\Commands;

use App\Http\Middleware\RequireRole;
use App\Http\Middleware\RequireVerifiedEmail;
use Illuminate\Console\Command;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/**
 * API dokümanını gerçek rota listesinden üretir (docs/API.md). Rol ve istek sınırı rotadan okunur, açıklama aşağıdadır.
 * Açıklaması olmayan veya artık var olmayan uç nokta komutu (ve testi) düşürür; doküman bu yüzden bayatlamaz.
 */
class ApiDocs extends Command
{
    protected $signature = 'park:api-docs {--output= : Yazılacak dosya (varsayılan: docs/API.md)}';

    protected $description = 'Rota listesinden API dokümanını (docs/API.md) üretir.';

    private const ROLES = [
        'platform_admin' => 'platform yöneticisi',
        'business_admin' => 'işletme yöneticisi',
        'staff' => 'personel',
        'customer' => 'müşteri',
    ];

    /** Bölüm => ['METOT yol' => açıklama]. Personel için gereken izin açıklamanın sonunda parantez içindedir. */
    private const GROUPS = [
        'Kayıt, giriş ve parola' => [
            'POST auth/register' => 'Müşteri kaydı.',
            'POST auth/register-business' => 'İşletme başvurusu; platform yöneticisi onaylayana kadar giriş yapılamaz.',
            'POST auth/login' => 'Giriş. Müşteri ve personele belirteç, yöneticilere kısa ömürlü doğrulama belirteci döner.',
            'POST auth/activate' => 'Yönetici veya personel hesabını kodla etkinleştirir ve parolasını belirler.',
            'POST auth/mfa/setup' => 'İki aşamalı doğrulama kurulumunu başlatır (doğrulama belirteciyle).',
            'POST auth/mfa/confirm' => 'Kurulumu ilk kodla tamamlar; kurtarma kodlarını döndürür.',
            'POST auth/mfa/verify' => 'Doğrulama veya kurtarma koduyla girişi tamamlar.',
            'POST auth/email/verify' => 'E-posta adresini bağlantıdaki kodla doğrular.',
            'POST auth/email/resend' => 'Doğrulama e-postasını yeniden gönderir.',
            'POST auth/password/forgot' => 'Parola sıfırlama bağlantısı ister. Hesabın var olup olmadığı yanıttan anlaşılmaz.',
            'POST auth/password/reset' => 'Bağlantıdaki kodla yeni parola belirler; bütün oturumlar kapanır.',
            'GET auth/me' => 'Oturumdaki kullanıcı.',
            'POST auth/logout' => 'Kullanılan belirteci iptal eder.',
        ],
        'Hesap' => [
            'PATCH account/profile' => 'Ad ve e-posta günceller.',
            'GET account/sessions' => 'Açık mobil ve web oturumları.',
            'DELETE account/sessions/{key}' => 'Bir oturumu kapatır.',
            'POST account/sessions/revoke-others' => 'Kullanılan dışındaki bütün oturumları kapatır.',
            'POST auth/password/change' => 'Parola değiştirir; diğer oturumlar kapanır.',
            'POST auth/two-factor/recovery-codes' => 'Kurtarma kodlarını yeniler.',
            'POST account/delete' => 'Müşteri hesabını siler (kişisel bilgiler anonimleştirilir).',
            'GET notification-preferences' => 'E-posta bildirim tercihleri.',
            'PUT notification-preferences' => 'E-posta bildirim tercihlerini kaydeder.',
        ],
        'Bildirimler ve geri bildirim' => [
            'GET notifications' => 'Kullanıcının bildirimleri.',
            'GET notifications/unread-count' => 'Okunmamış bildirim sayısı.',
            'POST notifications/{notification}/read' => 'Bildirimi okundu sayar.',
            'POST notifications/read-all' => 'Bütün bildirimleri okundu sayar.',
            'GET feedback' => 'Kullanıcının geri bildirimleri.',
            'POST feedback' => 'Yeni geri bildirim.',
            'GET feedback/{ticket}' => 'Geri bildirim ve mesajları.',
            'POST feedback/{ticket}/messages' => 'Geri bildirime yanıt yazar.',
        ],
        'Müşteri' => [
            'GET vehicles' => 'Müşterinin araçları.',
            'POST vehicles' => 'Araç ekler.',
            'PATCH vehicles/{vehicle}' => 'Marka, model ve rengi günceller (plaka değişmez).',
            'DELETE vehicles/{vehicle}' => 'Aracı siler; rezervasyonu veya aboneliği sürüyorsa silinmez.',
            'GET lots' => 'Otopark arama: çalışma saatleri, tarife ve kampanyalar.',
            'GET lots/{parkingLot}/availability' => 'Seçilen saat aralığında yerlerin durumu ve tahmini ücret.',
            'POST reservations/holds' => 'Yeri 5 dakikalığına ayırır.',
            'POST reservations/{reservation}/confirm' => 'Ayrılan yeri onaylar; QR kodu üretilir.',
            'POST reservations/{reservation}/extend' => 'Rezervasyon süresini uzatır.',
            'POST reservations/{reservation}/cancel' => 'Rezervasyonu iptal eder.',
            'GET reservations' => 'Müşterinin rezervasyonları.',
            'GET reservations/{reservation}' => 'Rezervasyon ayrıntısı ve QR kodu.',
            'GET subscriptions' => 'Müşterinin abonelikleri.',
            'GET subscriptions/{subscription}' => 'Abonelik ayrıntısı.',
            'GET authorized-pickups' => 'Aracı teslim alabilecek kişiler.',
            'POST authorized-pickups' => 'Teslim yetkilisi ekler.',
            'DELETE authorized-pickups/{pickup}' => 'Teslim yetkisini kaldırır.',
        ],
        'Giriş-çıkış ve ödeme' => [
            'POST parking-lots/{parkingLot}/qr/verify' => 'QR kodunu doğrular (QR veya giriş-çıkış izni).',
            'GET parking-lots/{parkingLot}/reservations/lookup' => 'Plakanın rezervasyonunu bulur (QR veya giriş-çıkış izni).',
            'GET parking-lots/{parkingLot}/subscriptions/lookup' => 'Plakanın geçerli aboneliğini bulur (giriş-çıkış izni).',
            'GET parking-lots/{parkingLot}/walk-in/spots' => 'Şu an seçilebilecek yerler (giriş-çıkış izni).',
            'POST parking-lots/{parkingLot}/entries' => 'Araç girişi: QR, rezervasyon, abonelik veya rezervasyonsuz (giriş-çıkış izni).',
            'GET parking-lots/{parkingLot}/sessions' => 'İçerideki ve çıkış yapmış araçlar (giriş-çıkış veya ödeme izni).',
            'GET parking-lots/{parkingLot}/sessions/{session}' => 'Park işlemi ayrıntısı (giriş-çıkış veya ödeme izni).',
            'POST parking-lots/{parkingLot}/sessions/{session}/checkout' => 'Ücreti hesaplar ve 15 dakika sabitler (giriş-çıkış izni).',
            'POST parking-lots/{parkingLot}/sessions/{session}/exit' => 'Çıkışı tamamlar; teslim kodu veya teslim alan bilgisi gerekir (giriş-çıkış izni).',
            'GET parking-lots/{parkingLot}/sessions/{session}/authorized-pickups' => 'Rezervasyon veya abonelik sahibinin teslim yetkilileri (giriş-çıkış izni).',
            'GET parking-lots/{parkingLot}/sessions/{session}/receipt' => 'Giriş veya çıkış fişi (giriş-çıkış veya ödeme izni).',
            'GET parking-lots/{parkingLot}/sessions/{session}/payments' => 'İşlemin ödeme kayıtları (giriş-çıkış veya ödeme izni).',
            'POST parking-lots/{parkingLot}/sessions/{session}/payments' => 'Ödeme kaydı ekler (ödeme izni).',
            'PATCH parking-lots/{parkingLot}/payments/{payment}' => 'Bekleyen ödemenin yöntemini değiştirir (ödeme izni).',
            'POST parking-lots/{parkingLot}/payments/{payment}/mark-paid' => 'Bekleyen ödemeyi alındı sayar (ödeme izni).',
            'POST parking-lots/{parkingLot}/payments/{payment}/cancel' => 'Ödeme kaydını iptal eder; alınmış ödemeyi yalnızca yönetici iptal eder (ödeme izni).',
            'GET parking-lots/{parkingLot}/sessions/{session}/corrections' => 'İşlemin düzeltme kayıtları (giriş-çıkış veya ödeme izni).',
            'POST parking-lots/{parkingLot}/sessions/{session}/corrections' => 'Tamamlanmış işleme gerekçeli düzeltme ekler (yalnızca yönetici).',
            'GET parking-lots/{parkingLot}/corrections/summary' => 'Düzeltilmiş işlemlerin özeti (giriş-çıkış veya ödeme izni).',
        ],
        'Otopark ve park yerleri' => [
            'GET parking-lots' => 'Kullanıcının erişebildiği otoparklar.',
            'POST parking-lots' => 'Otopark ekler.',
            'GET parking-lots/{parkingLot}' => 'Otopark ayrıntısı ve ayarları.',
            'PATCH parking-lots/{parkingLot}' => 'Otopark bilgilerini günceller.',
            'GET parking-lots/{parkingLot}/capacity' => 'Boş, dolu, rezerve ve hizmet dışı sayıları.',
            'GET parking-lots/{parkingLot}/plan' => 'Yerleşim planı.',
            'GET parking-lots/{parkingLot}/spots' => 'Park yerleri.',
            'POST parking-lots/{parkingLot}/spots' => 'Park yeri ekler (yer düzenleme izni).',
            'POST parking-lots/{parkingLot}/spots/bulk' => 'Bir sıra halinde toplu yer ekler (yer düzenleme izni).',
            'POST parking-lots/{parkingLot}/spots/import' => 'CSV metninden toplu yer ekler (yer düzenleme izni).',
            'PATCH parking-lots/{parkingLot}/spots/{spot}' => 'Yerin kodunu, konumunu veya durumunu değiştirir (yer düzenleme izni).',
            'DELETE parking-lots/{parkingLot}/spots/{spot}' => 'Hiç kullanılmamış yeri siler (yer düzenleme izni).',
            'PATCH parking-lots/{parkingLot}/working-hours' => 'Haftalık çalışma saatleri.',
            'GET parking-lots/{parkingLot}/closures' => 'Geçici kapanışlar.',
            'POST parking-lots/{parkingLot}/closures' => 'Geçici kapanış ekler.',
            'DELETE parking-lots/{parkingLot}/closures/{closure}' => 'Kapanışı iptal eder.',
            'PATCH parking-lots/{parkingLot}/reservation-settings' => 'Rezervasyon kuralları.',
            'PATCH parking-lots/{parkingLot}/walk-in-settings' => 'Rezervasyonsuz araç kabulü.',
            'PATCH parking-lots/{parkingLot}/subscription-settings' => 'Abonelik modeli (genel veya sabit yer).',
            'PATCH parking-lots/{parkingLot}/refund-settings' => 'Abonelik iade kuralı.',
            'PATCH parking-lots/{parkingLot}/handover-settings' => 'Teslim kodu zorunluluğu.',
        ],
        'Rezervasyon, tarife, abonelik ve kampanya yönetimi' => [
            'GET parking-lots/{parkingLot}/reservations' => 'Otoparkın rezervasyonları.',
            'POST parking-lots/{parkingLot}/reservations/{reservation}/extend' => 'Müşteri adına süre uzatır (giriş-çıkış izni).',
            'POST parking-lots/{parkingLot}/reservations/{reservation}/cancel' => 'Rezervasyonu işletme adına iptal eder.',
            'GET parking-lots/{parkingLot}/tariffs' => 'Tarife sürümleri.',
            'POST parking-lots/{parkingLot}/tariffs' => 'Yeni tarife sürümü ekler.',
            'GET parking-lots/{parkingLot}/tariffs/current' => 'Geçerli tarife.',
            'GET parking-lots/{parkingLot}/fee-preview' => 'Verilen süre için ücret önizlemesi.',
            'GET parking-lots/{parkingLot}/subscriptions' => 'Abonelikler.',
            'POST parking-lots/{parkingLot}/subscriptions' => 'Abonelik satar.',
            'POST parking-lots/{parkingLot}/subscriptions/{subscription}/cancel' => 'Aboneliği iptal eder; iade kaydı kurala göre oluşur.',
            'GET parking-lots/{parkingLot}/subscriptions/{subscription}/refund-preview' => 'İptal edilirse iade edilecek tutar.',
            'GET parking-lots/{parkingLot}/refunds' => 'İade kayıtları.',
            'POST parking-lots/{parkingLot}/refunds/{refund}/complete' => 'İadeyi yapıldı sayar.',
            'GET campaigns' => 'Kampanyalar.',
            'POST campaigns' => 'Kampanya ekler.',
            'PUT campaigns/{campaign}' => 'Kampanyayı günceller.',
            'PATCH campaigns/{campaign}/status' => 'Kampanyayı durdurur veya sürdürür.',
            'DELETE campaigns/{campaign}' => 'Hiç kullanılmamış kampanyayı siler.',
            'GET blocked-plates' => 'İstenmeyen plakalar (`q` ile arama).',
            'POST blocked-plates' => 'Plakayı nedeniyle listeye ekler; süren işlemlerini `open` alanında bildirir.',
            'DELETE blocked-plates/{blockedPlate}' => 'Plakayı listeden çıkarır.',
            'GET parking-lots/{parkingLot}/blocked-plates/lookup' => 'Kapıda istenmeyen plaka sorgusu (giriş-çıkış izni).',
        ],
        'Personel, raporlar ve denetim' => [
            'GET dashboard' => 'Gösterge paneli özetleri.',
            'GET staff' => 'Personel listesi.',
            'POST staff' => 'Personel ekler; aktivasyon kodu döner.',
            'PATCH staff/{staff}' => 'Personelin izinlerini, otoparklarını veya durumunu değiştirir.',
            'POST staff/{staff}/activation' => 'Aktivasyon kodunu yeniler.',
            'GET reports' => 'Kullanıcının görebildiği raporlar.',
            'GET reports/{report}' => 'Rapor verisi (rapora göre değişen izin).',
            'GET reports/{report}/export' => 'Raporu Excel, CSV veya PDF olarak indirir (rapora göre değişen izin).',
            'GET audit-logs' => 'İşletmenin denetim kayıtları.',
            'GET audit-logs/filters' => 'Denetim kaydı süzgeç seçenekleri.',
        ],
        'Platform yönetimi' => [
            'GET platform/overview' => 'Platform özeti.',
            'GET platform/activity' => 'Platform düzeyindeki son işlemler.',
            'GET platform/system-log' => 'Uygulama hata günlüğü (parola ve belirteçler maskelenir).',
            'GET platform/applications' => 'İşletme başvuruları.',
            'GET platform/businesses' => 'İşletmeler.',
            'POST platform/businesses' => 'İşletme ve yöneticisini oluşturur.',
            'PATCH platform/businesses/{business}/status' => 'İşletmeyi onaylar, reddeder, açar veya kapatır.',
            'PATCH platform/businesses/{business}/phone-verification' => 'Başvuru telefonunu doğrulandı veya doğrulanmadı sayar.',
            'GET platform/businesses/{business}/summary' => 'İşletme özeti.',
            'GET platform/businesses/{business}/admins' => 'İşletmenin yöneticileri.',
            'POST platform/businesses/{business}/admins/{admin}/reset-two-factor' => 'Yöneticinin iki aşamalı doğrulamasını sıfırlar.',
            'POST platform/businesses/{business}/admins/{admin}/activation' => 'Yöneticinin aktivasyon kodunu yeniler.',
            'GET platform/feedback' => 'Gelen geri bildirimler.',
            'GET platform/feedback/summary' => 'Geri bildirim sayıları.',
            'GET platform/feedback/{ticket}' => 'Geri bildirim ayrıntısı.',
            'PATCH platform/feedback/{ticket}' => 'Durum ve önceliği değiştirir.',
            'POST platform/feedback/{ticket}/messages' => 'Yanıt veya iç not yazar.',
        ],
    ];

    public function handle(): int
    {
        $routes = $this->routes();
        $documented = array_merge(...array_map(array_keys(...), array_values(self::GROUPS)));

        $problems = [
            ...array_map(fn ($key) => "Açıklaması yok: {$key}", array_diff(array_keys($routes), $documented)),
            ...array_map(fn ($key) => "Böyle bir rota yok: {$key}", array_diff($documented, array_keys($routes))),
        ];

        if ($problems !== []) {
            throw new RuntimeException(implode("\n", $problems));
        }

        $path = $this->option('output') ?: base_path('docs/API.md');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $this->render($routes));

        $this->info(count($routes).' uç nokta → '.$path);

        return self::SUCCESS;
    }

    /** @return array<string, LaravelRoute> */
    private function routes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes[$method.' '.substr($route->uri(), strlen('api/v1/'))] = $route;
                }
            }
        }

        return $routes;
    }

    /** @param  array<string, LaravelRoute>  $routes */
    private function render(array $routes): string
    {
        $out = <<<'MD'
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

        MD;

        foreach (self::GROUPS as $title => $items) {
            $out .= "\n## {$title}\n\n| Metot | Yol | Kim | Açıklama |\n|---|---|---|---|\n";

            foreach ($items as $key => $text) {
                [$method, $uri] = explode(' ', $key, 2);
                $out .= "| {$method} | `/{$uri}` | {$this->who($routes[$key])} | {$text} |\n";
            }
        }

        return $out;
    }

    private function who(LaravelRoute $route): string
    {
        $middleware = $route->gatherMiddleware();

        if (! in_array('auth:sanctum', $middleware, true)) {
            return 'herkes';
        }

        if (str_contains($route->uri(), 'auth/mfa/')) {
            return 'doğrulama belirteci';
        }

        $who = 'giriş yapmış herkes';

        foreach ($middleware as $name) {
            if (str_starts_with($name, RequireRole::class.':')) {
                $roles = explode(',', substr($name, strlen(RequireRole::class) + 1));
                $who = implode(', ', array_map(fn ($role) => self::ROLES[$role], $roles));
            }
        }

        return $who.(in_array(RequireVerifiedEmail::class, $middleware, true) ? ' (e-postası doğrulanmış)' : '');
    }
}
