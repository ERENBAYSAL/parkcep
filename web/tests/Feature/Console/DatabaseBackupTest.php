<?php

namespace Tests\Feature\Console;

use App\Services\DatabaseBackup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/park-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    private function service(): DatabaseBackup
    {
        return new DatabaseBackup($this->dir);
    }

    private function fakeDump(string $name, bool $complete = true): string
    {
        $path = $this->dir.'/'.$name;

        file_put_contents($path, gzencode("-- MySQL dump\nCREATE TABLE `x` (id int);\n".($complete ? "-- Dump completed on 2026-11-27 10:00:00\n" : '')));

        return $path;
    }

    public function test_the_dump_command_is_safe_and_complete(): void
    {
        $c = ['host' => 'db.local', 'port' => '3307', 'socket' => null, 'database' => 'park', 'username' => 'park_app', 'password' => 'cok-gizli'];

        $command = $this->service()->dumpCommand($c, '/usr/bin/mysqldump');

        $this->assertSame('/usr/bin/mysqldump', $command[0]);
        $this->assertContains('--single-transaction', $command);
        $this->assertContains('--host=db.local', $command);
        $this->assertContains('--port=3307', $command);
        $this->assertContains('--user=park_app', $command);
        $this->assertSame('park', end($command));
        $this->assertStringNotContainsString('cok-gizli', implode(' ', $command), 'Parola komut satırında olmamalı.');

        $socket = $this->service()->dumpCommand(['socket' => '/tmp/mysql.sock'] + $c);

        $this->assertContains('--socket=/tmp/mysql.sock', $socket);
        $this->assertNotContains('--host=db.local', $socket);
    }

    public function test_a_dry_run_shows_the_command_and_writes_nothing(): void
    {
        $this->artisan('park:backup', ['--dry-run' => true])
            ->expectsOutputToContain('MYSQL_PWD=***')
            ->expectsOutputToContain('mysqldump')
            ->assertSuccessful();
    }

    public function test_verification_accepts_only_complete_dumps(): void
    {
        $service = $this->service();

        $this->assertTrue($service->verify($this->fakeDump('park-yonetim-20261127-100000.sql.gz')));
        $this->assertFalse($service->verify($this->fakeDump('park-yonetim-20261127-100001.sql.gz', false)), 'Eksik yedek geçmemeli.');
        $this->assertFalse($service->verify($this->dir.'/yok.sql.gz'));

        file_put_contents($this->dir.'/bozuk.sql.gz', 'bu bir gzip dosyası değil');
        $this->assertFalse($service->verify($this->dir.'/bozuk.sql.gz'));
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        $service = $this->service();

        foreach (['20261125-010000', '20261126-010000', '20261127-010000', '20261128-010000'] as $stamp) {
            $this->fakeDump("park-yonetim-{$stamp}.sql.gz");
        }

        file_put_contents($this->dir.'/baska-dosya.txt', 'dokunulmamalı');

        $deleted = $service->retain(2);

        $this->assertCount(2, $deleted);
        $this->assertSame(
            ['park-yonetim-20261128-010000.sql.gz', 'park-yonetim-20261127-010000.sql.gz'],
            array_map('basename', $service->files())
        );
        $this->assertFileExists($this->dir.'/baska-dosya.txt');

        $this->assertCount(1, $service->retain(0), 'En az bir yedek her zaman saklanır.');
        $this->assertCount(1, $service->files());
    }

    public function test_a_real_backup_is_complete_and_readable_when_mysqldump_exists(): void
    {
        $service = $this->service();

        if ($service->binary('mysqldump') === null) {
            $this->markTestSkipped('mysqldump kurulu değil.');
        }

        $result = $service->backup();

        $this->assertFileExists($result['path']);
        $this->assertGreaterThan(1000, $result['bytes']);
        $this->assertTrue($service->verify($result['path']));

        $sql = (string) gzdecode((string) file_get_contents($result['path']));

        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertStringContainsString('CREATE TABLE `reservations`', $sql);
        $this->assertStringNotContainsString((string) config('database.connections.'.config('database.default').'.password').'@', $sql);
    }

    public function test_restore_refuses_missing_broken_and_unconfirmed_backups(): void
    {
        $this->artisan('park:restore', ['file' => 'olmayan.sql.gz'])
            ->expectsOutputToContain('bulunamadı')
            ->assertFailed();

        file_put_contents($this->dir.'/park-yonetim-bozuk.sql.gz', gzencode("CREATE TABLE x (id int);\n"));
        $this->app->bind(DatabaseBackup::class, fn () => new DatabaseBackup($this->dir));

        $this->artisan('park:restore', ['file' => 'park-yonetim-bozuk.sql.gz', '--force' => true])
            ->expectsOutputToContain('bozuk veya eksik')
            ->assertFailed();

        $this->fakeDump('park-yonetim-20261127-100000.sql.gz');
        $database = (string) config('database.connections.'.config('database.default').'.database');

        $this->artisan('park:restore', ['file' => 'park-yonetim-20261127-100000.sql.gz'])
            ->expectsQuestion("Devam etmek için veritabanı adını yazın ({$database})", 'yanlis-ad')
            ->expectsOutputToContain('eşleşmedi')
            ->assertFailed();
    }

    public function test_restore_in_production_needs_the_force_flag(): void
    {
        $this->app->bind(DatabaseBackup::class, fn () => new DatabaseBackup($this->dir));
        $this->fakeDump('park-yonetim-20261127-100000.sql.gz');

        $this->app['env'] = 'production';

        $this->artisan('park:restore', ['file' => 'park-yonetim-20261127-100000.sql.gz'])
            ->expectsOutputToContain('--force gerekir')
            ->assertFailed();
    }
}
