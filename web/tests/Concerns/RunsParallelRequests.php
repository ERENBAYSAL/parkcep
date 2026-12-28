<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gercek eszamanlilik testi: istekler AYRI PHP surecleri olarak ayni anda gonderilir.
 *
 * Normal testler tek bir veritabani islemi icinde calisir ve baska sureclere gorunmez; bu yuzden bu testler veriyi
 * gercekten yazar (commit) ve her testten sonra tablolari bosaltir. Yalnizca adi "_test" ile biten veritabaninda calisir.
 */
trait RunsParallelRequests
{
    private bool $raceDatabaseReady = false;

    protected function prepareCommittedDatabase(): void
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! str_ends_with($database, '_test')) {
            $this->markTestSkipped('Eszamanlilik testleri yalnizca "_test" ile biten veritabaninda calisir.');
        }

        if (! Schema::hasTable('users')) {
            Artisan::call('migrate:fresh', ['--force' => true]);
        }

        $this->truncateAllTables();
        $this->raceDatabaseReady = true;
    }

    protected function cleanUpCommittedDatabase(): void
    {
        if ($this->raceDatabaseReady) {
            $this->truncateAllTables();
        }
    }

    protected function truncateAllTables(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        foreach (Schema::getTables(DB::getDatabaseName()) as $table) {
            if ($table['name'] !== 'migrations') {
                DB::table($table['name'])->truncate();
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    /** @return array<string, string> */
    private function raceEnvironment(): array
    {
        $connection = (array) config('database.connections.'.config('database.default'));

        $env = array_map('strval', getenv());
        unset($env['DB_URL']);

        return array_merge($env, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => (string) config('database.default'),
            'DB_HOST' => (string) ($connection['host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($connection['port'] ?? '3306'),
            'DB_DATABASE' => (string) ($connection['database'] ?? ''),
            'DB_USERNAME' => (string) ($connection['username'] ?? ''),
            'DB_PASSWORD' => (string) ($connection['password'] ?? ''),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ]);
    }

    /**
     * Istekleri AYNI ANDA gonderir ve sonuclarini (istek sirasiyla) dondurur.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: array}>  $requests  [yontem, adres, belirtec, govde]
     * @return list<array{status: int, code?: ?string, id?: ?int, message?: ?string, error?: string}>
     */
    protected function race(array $requests, float $warmup = 2.5): array
    {
        $script = base_path('tests/Support/race_worker.php');
        $startAt = microtime(true) + $warmup;
        $env = $this->raceEnvironment();
        $running = [];

        foreach ($requests as [$method, $uri, $token, $body]) {
            $payload = json_encode(['method' => $method, 'uri' => $uri, 'token' => $token, 'body' => $body], JSON_THROW_ON_ERROR);

            $process = proc_open(
                [PHP_BINARY, $script, sprintf('%.6F', $startAt), $payload],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env
            );

            $this->assertIsResource($process, 'Isci sureci baslatilamadi.');

            $running[] = [$process, $pipes];
        }

        $results = [];

        foreach ($running as [$process, $pipes]) {
            $out = (string) stream_get_contents($pipes[1]);
            $err = (string) stream_get_contents($pipes[2]);

            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);

            $lines = array_values(array_filter(array_map('trim', explode("\n", $out))));
            $decoded = $lines === [] ? null : json_decode((string) end($lines), true);

            $results[] = is_array($decoded)
                ? $decoded
                : ['status' => 0, 'error' => 'Cikti cozumlenemedi: '.substr($out.' '.$err, 0, 600)];
        }

        return $results;
    }

    /** @param list<array> $results */
    protected function countStatus(array $results, int $status): int
    {
        return count(array_filter($results, fn (array $r) => ($r['status'] ?? 0) === $status));
    }

    /** @param list<array> $results */
    protected function describeResults(array $results): string
    {
        return json_encode(array_map(fn (array $r) => [$r['status'] ?? 0, $r['code'] ?? ($r['error'] ?? null)], $results), JSON_UNESCAPED_UNICODE);
    }

    /** Hic istek 5xx (ornegin kilit cikmazi) veya isci hatasi vermemeli. */
    protected function assertNoServerErrors(array $results): void
    {
        foreach ($results as $result) {
            $this->assertGreaterThan(0, $result['status'] ?? 0, 'Isci hatasi: '.json_encode($result, JSON_UNESCAPED_UNICODE));
            $this->assertLessThan(500, $result['status'], 'Sunucu hatasi: '.json_encode($result, JSON_UNESCAPED_UNICODE));
        }
    }
}
