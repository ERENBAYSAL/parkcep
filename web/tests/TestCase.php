<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Arac girisinde zorunlu olan bilgiler. */
    public const ENTRY_DETAILS = [
        'vehicle_brand' => 'Renault',
        'vehicle_model' => 'Clio',
        'vehicle_color' => 'Beyaz',
        'drop_off_name' => 'Ali Veli',
        'drop_off_phone' => '0532 111 22 33',
    ];

    /**
     * Arac girisi isteklerinde (".../entries") zorunlu arac/kisi bilgileri verilmemisse tamamlanir; boylece giris kuralini
     * sinayan testler yalnizca kendi konusunu yazar. Eksik bilgiyi sinamak icin alan acikca null gonderilir.
     */
    public function postJson($uri, array $data = [], array $headers = [], $options = 0)
    {
        if ($data !== [] && str_ends_with((string) $uri, '/entries')) {
            $data += self::ENTRY_DETAILS;
        }

        return parent::postJson($uri, $data, $headers, $options);
    }

    /**
     * Guvenlik: testler (RefreshDatabase veritabanini siler) asla "_test" ile
     * bitmeyen bir veritabaninda calismaz.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' && ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Test veritabani '{$database}' guvenli degil: adi '_test' ile bitmeli. Testler durduruldu."
            );
        }

        return $app;
    }
}
