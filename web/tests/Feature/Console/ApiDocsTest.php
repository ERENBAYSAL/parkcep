<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_the_api_document_covers_every_route_and_is_up_to_date(): void
    {
        $path = storage_path('framework/testing/API.md');

        $this->artisan('park:api-docs', ['--output' => $path])->assertSuccessful();

        $doc = File::get($path);
        File::delete($path);

        $this->assertStringContainsString('| POST | `/auth/login` | herkes |', $doc);
        $this->assertStringContainsString('| GET | `/audit-logs` | işletme yöneticisi |', $doc);
        $this->assertSame($doc, File::get(base_path('docs/API.md')), 'docs/API.md eski: php artisan park:api-docs çalıştırın.');
    }
}
