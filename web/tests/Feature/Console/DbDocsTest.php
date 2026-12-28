<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DbDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_database_document_covers_every_table_and_draws_the_relations(): void
    {
        $path = storage_path('framework/testing/DATABASE.md');

        File::delete($path);

        $this->artisan('park:db-docs', ['--output' => $path])->assertSuccessful();

        $doc = File::get($path);

        $this->assertStringContainsString('erDiagram', $doc);
        $this->assertStringContainsString('parking_lots ||--o{ parking_spots', $doc);

        foreach (Schema::getTables() as $table) {
            if ($table['name'] !== 'migrations') {
                $this->assertStringContainsString("### `{$table['name']}`", $doc, "{$table['name']} dokümanda yok.");
            }
        }

        // Bütünlük kuralları dokümanda görünür: tek aktif işlem indeksleri ve değiştirilemez kayıt notları.
        $this->assertStringContainsString('active_spot_id', $doc);
        $this->assertStringContainsString('Denetim kaydı', $doc);
        $this->assertStringContainsString('RESTRICT', $doc);

        File::delete($path);
    }
}
