<?php

/**
 * Eszamanlilik testleri icin isci sureci (yalnizca testlerde kullanilir).
 *
 * Uygulamayi acar, veritabani baglantisini kurar, verilen ana kadar bekler ve sonra gercek HTTP cekirdeginden
 * (yonlendirme, ara katmanlar, denetleyici, servis, veritabani kilitleri) TEK bir istek gonderir.
 * Sonucu tek satir JSON olarak yazar: {"status":201,"code":null,"id":12}
 *
 * Kullanim: php race_worker.php <baslangic-zamani(microtime)> <json {method, uri, token, body}>
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';

$startAt = (float) ($argv[1] ?? 0);
$job = json_decode($argv[2] ?? '{}', true) ?: [];

try {
    $app = require __DIR__.'/../../bootstrap/app.php';

    /** @var Kernel $kernel */
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $app['db']->connection()->getPdo();   // baglanti bariyerden ONCE kurulur: gecikme farki olmasin

    while (microtime(true) < $startAt) {
        usleep(100);
    }

    $body = $job['body'] ?? [];
    $server = [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.($job['token'] ?? ''),
    ];

    $request = Request::create($job['uri'], $job['method'], [], [], [], $server, $body === [] ? null : json_encode($body));

    $response = $kernel->handle($request);
    $data = json_decode($response->getContent(), true);

    echo json_encode([
        'status' => $response->getStatusCode(),
        'code' => $data['code'] ?? null,
        'id' => $data['data']['id'] ?? null,
        'message' => $data['message'] ?? null,
    ]), PHP_EOL;

    $kernel->terminate($request, $response);
} catch (Throwable $e) {
    echo json_encode(['status' => 0, 'error' => get_class($e).': '.$e->getMessage()]), PHP_EOL;
}
