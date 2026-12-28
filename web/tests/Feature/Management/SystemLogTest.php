<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class SystemLogTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/park-log-'.uniqid().'.log';
        config(['logging.channels.single.path' => $this->path]);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function platform()
    {
        return $this->makeUser(UserRole::PlatformAdmin);
    }

    private function writeLog(): void
    {
        file_put_contents($this->path, <<<'LOG'
[2026-12-02 10:00:00] local.ERROR: Rapor hazırlanamadı token=SIRTOKEN456 {"user":"ayse@example.com"}
#0 /app/Services/Rapor.php(10): fail()
#1 {main}
[2026-12-02 10:01:00] local.WARNING: Yavaş sorgu bulundu
[2026-12-02 10:02:00] local.DEBUG: E-posta gövdesi https://app.test/email/verify?email=ayse@example.com&token=SIRTOKEN123
[2026-12-02 10:03:00] local.INFO: Bilgi satırı
[2026-12-02 10:04:00] local.CRITICAL: Veritabanı yok password=cok-gizli Authorization: Bearer abc.def.ghi
LOG);
    }

    public function test_only_serious_entries_are_listed_newest_first_and_secrets_are_masked(): void
    {
        $this->writeLog();
        Sanctum::actingAs($this->platform());

        $response = $this->getJson('/api/v1/platform/system-log')->assertOk();
        $items = $response->json('data');

        $this->assertSame(['CRITICAL', 'ERROR'], array_column($items, 'level'), 'Yalnızca hatalar, en yeni önce.');
        $this->assertSame(2, $response->json('meta.total'));
        $this->assertStringContainsString('#0 /app/Services/Rapor.php(10)', $items[1]['detail']);

        $body = $response->getContent();

        foreach (['SIRTOKEN456', 'SIRTOKEN123', 'ayse@example.com', 'cok-gizli', 'abc.def.ghi'] as $secret) {
            $this->assertStringNotContainsString($secret, $body, "{$secret} sızmamalı");
        }

        $this->assertStringContainsString('a***@example.com', $body);
        $this->assertStringContainsString('[gizlendi]', $body);
    }

    public function test_the_warning_level_and_the_search_work(): void
    {
        $this->writeLog();
        Sanctum::actingAs($this->platform());

        $this->getJson('/api/v1/platform/system-log?level=warning')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson('/api/v1/platform/system-log?level=warning&q=sorgu')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/platform/system-log?q=olmayan-bir-sey')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/platform/system-log?level=debug')->assertStatus(422);
        $this->getJson('/api/v1/platform/system-log?per_page=1')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_missing_file_gives_an_empty_list_and_a_huge_file_is_only_tailed(): void
    {
        Sanctum::actingAs($this->platform());

        $this->getJson('/api/v1/platform/system-log')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.file', null);

        file_put_contents($this->path, str_repeat("[2026-12-01 09:00:00] local.ERROR: eski kayıt\n", 40000));
        file_put_contents($this->path, "[2026-12-02 11:00:00] local.ERROR: en yeni kayıt\n", FILE_APPEND);

        $response = $this->getJson('/api/v1/platform/system-log?per_page=1')->assertOk();

        $this->assertTrue($response->json('meta.truncated'));
        $this->assertSame('en yeni kayıt', $response->json('data.0.message'));
    }

    public function test_viewing_the_log_is_audited(): void
    {
        $this->writeLog();
        Sanctum::actingAs($this->platform());

        $this->getJson('/api/v1/platform/system-log')->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'system_log.viewed']);
    }

    public function test_only_the_platform_admin_can_read_it(): void
    {
        $this->writeLog();
        $business = $this->makeBusiness('A');

        foreach ([$this->makeUser(UserRole::BusinessAdmin, $business), $this->makeUser(UserRole::Staff, $business), $this->makeUser(UserRole::Customer)] as $denied) {
            Sanctum::actingAs($denied);

            $this->getJson('/api/v1/platform/system-log')->assertStatus(403);
        }

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/platform/system-log')->assertStatus(401);
    }
}
