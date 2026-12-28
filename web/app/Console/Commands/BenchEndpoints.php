<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\ParkingLot;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ana ekranların UYGULAMA İÇİ yanıt süresini ve sorgu sayısını ölçer (ağ ve web sunucusu hariç).
 * Veritabanındaki veri büyüdükçe komutu yeniden çalıştırıp yavaşlayan ekranı erkenden yakalamak için.
 */
class BenchEndpoints extends Command
{
    protected $signature = 'park:bench
        {--runs=20 : Her uç için ölçülecek istek sayısı}
        {--email= : Ölçümü yapacak işletme yöneticisinin e-postası (boşsa ilk etkinleştirilmiş yönetici)}';

    protected $description = 'Ana ekranların yanıt süresini ve sorgu sayısını ölçer (performans ölçümü).';

    public function handle(Kernel $kernel): int
    {
        $runs = max(2, min(200, (int) $this->option('runs')));

        $user = User::query()
            ->where('role', UserRole::BusinessAdmin->value)
            ->where('is_active', true)
            ->whereNotNull('activated_at')
            ->when($this->option('email'), fn ($query, $email) => $query->where('email', $email))
            ->orderBy('id')
            ->first();

        if ($user === null) {
            $this->error('Ölçüm için etkin ve aktivasyonu tamamlanmış bir işletme yöneticisi bulunamadı (önce demo hesapları kurun: php artisan park:demo-accounts).');

            return self::FAILURE;
        }

        $this->line("Ölçümü yapan yönetici: {$user->email}");

        $lot = ParkingLot::withoutGlobalScopes()->where('business_id', $user->business_id)->orderBy('id')->first();
        $from = now('Europe/Istanbul')->subDays(30)->toDateString();
        $to = now('Europe/Istanbul')->addDays(30)->toDateString();

        $endpoints = [
            'dashboard' => '/api/v1/dashboard',
            'otoparklar' => '/api/v1/parking-lots',
            'rapor: gelir' => "/api/v1/reports/revenue?date_from={$from}&date_to={$to}",
            'rapor: rezervasyon' => "/api/v1/reports/reservations?date_from={$from}&date_to={$to}",
            'denetim kayıtları' => '/api/v1/audit-logs',
            'bildirimler' => '/api/v1/notifications',
            'personel' => '/api/v1/staff',
        ];

        if ($lot !== null) {
            $endpoints['rezervasyonlar (otopark)'] = "/api/v1/parking-lots/{$lot->id}/reservations";
            $endpoints['işlemler (otopark)'] = "/api/v1/parking-lots/{$lot->id}/sessions";
        }

        $token = $user->createToken('bench', ['*'], now()->addMinutes(15));
        $rows = [];
        $failures = [];
        $slowest = ['-', 0.0];

        try {
            foreach ($endpoints as $label => $uri) {
                $call = function () use ($kernel, $uri, $token) {
                    app('auth')->forgetGuards();

                    $request = Request::create($uri, 'GET', [], [], [], [
                        'HTTP_ACCEPT' => 'application/json',
                        'HTTP_AUTHORIZATION' => 'Bearer '.$token->plainTextToken,
                    ]);

                    $response = $kernel->handle($request);
                    $status = $response->getStatusCode();
                    $message = null;

                    if ($status >= 400) {
                        $decoded = json_decode((string) $response->getContent(), true);
                        $message = is_array($decoded) ? ($decoded['message'] ?? null) : null;
                    }

                    return [$status, $message];
                };

                [$status, $message] = $call(); // ısınma

                if ($status >= 400) {
                    // Reddedilen isteğin süresi anlamsızdır: ölçmeden nedenini kaydet.
                    $failures[$label] = [$status, $message];
                    $rows[] = [$label, $status, '-', '-', '-', '-', 'HATA'];

                    continue;
                }

                $times = [];
                $queries = [];

                DB::enableQueryLog();

                for ($i = 0; $i < $runs; $i++) {
                    DB::flushQueryLog();
                    $started = hrtime(true);
                    $call();
                    $times[] = (hrtime(true) - $started) / 1e6;
                    $queries[] = count(DB::getQueryLog());
                }

                DB::disableQueryLog();

                sort($times);

                $avg = array_sum($times) / count($times);
                $p95 = $times[max(0, (int) ceil(0.95 * count($times)) - 1)];

                if ($avg > $slowest[1]) {
                    $slowest = [$label, $avg];
                }

                $rows[] = [
                    $label,
                    $status,
                    number_format($avg, 1),
                    number_format($p95, 1),
                    number_format(max($times), 1),
                    (int) round(array_sum($queries) / count($queries)),
                    $avg > 250 || max($queries) > 40 ? 'yavaş?' : 'iyi',
                ];
            }
        } finally {
            $token->accessToken->delete();
        }

        $this->table(['Uç', 'Durum', 'Ort. ms', 'p95 ms', 'En yavaş ms', 'Sorgu', 'Not'], $rows);

        foreach ($failures as $label => [$status, $message]) {
            $this->warn("{$label}: HTTP {$status}".($message ? " - {$message}" : ''));
        }

        if (count($failures) === count($rows)) {
            $this->error('Tüm istekler reddedildi; ölçüm yapılamadı.');
            $this->line('Aktivasyonu ve iki aşamalı doğrulaması tamamlanmış bir yönetici ile deneyin, örn: php artisan park:bench --email=yonetici@demo.test');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Ölçüm tamamlandı: %d uç ölçüldü (her biri %d kez), %d uç reddedildi. En yavaş (ortalama): %s, %.1f ms. Süreler uygulama içidir; ağ ve web sunucusu hariç.',
            count($rows) - count($failures),
            $runs,
            count($failures),
            $slowest[0],
            $slowest[1]
        ));

        return self::SUCCESS;
    }
}
