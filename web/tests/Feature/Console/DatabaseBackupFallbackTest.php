<?php

namespace Tests\Feature\Console;

use App\Services\DatabaseBackup;
use Tests\TestCase;

class DatabaseBackupFallbackTest extends TestCase
{
    public function test_the_fallback_command_needs_no_extra_privilege(): void
    {
        $c = ['host' => 'db', 'port' => '3306', 'socket' => null, 'database' => 'park', 'username' => 'u', 'password' => 'p'];

        $fast = (new DatabaseBackup)->dumpCommand($c, null, true, true);
        $safe = (new DatabaseBackup)->dumpCommand($c, null, false, true);
        $maria = (new DatabaseBackup)->dumpCommand($c, null, true, false);

        $this->assertContains('--single-transaction', $fast);
        $this->assertContains('--set-gtid-purged=OFF', $fast);

        $this->assertContains('--lock-tables', $safe);
        $this->assertNotContains('--single-transaction', $safe);

        $this->assertNotContains('--set-gtid-purged=OFF', $maria, 'MariaDB bu seçeneği bilmez.');
    }
}
