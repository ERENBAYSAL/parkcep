<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Veritabanı yedekleme ve geri yükleme (MySQL/MariaDB, mysqldump + mysql istemcisi).
 * Yedekler storage/app/backups içine sıkıştırılmış (.sql.gz) yazılır; parola komut satırında asla görünmez (MYSQL_PWD).
 */
class DatabaseBackup
{
    public function __construct(private ?string $directory = null) {}

    public function directory(): string
    {
        return $this->directory ?? storage_path('app/backups');
    }

    /** @return array{host: string, port: string, socket: ?string, database: string, username: string, password: string} */
    public function connection(?string $database = null): array
    {
        $name = (string) config('database.default');
        $config = (array) config("database.connections.{$name}");

        if (! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Yedekleme yalnızca MySQL/MariaDB için desteklenir.');
        }

        return [
            'host' => (string) ($config['host'] ?? '127.0.0.1'),
            'port' => (string) ($config['port'] ?? '3306'),
            'socket' => ($config['unix_socket'] ?? '') !== '' ? (string) $config['unix_socket'] : null,
            'database' => $database ?: (string) ($config['database'] ?? ''),
            'username' => (string) ($config['username'] ?? ''),
            'password' => (string) ($config['password'] ?? ''),
        ];
    }

    public function binary(string $name): ?string
    {
        $dirs = array_merge(
            array_filter(explode(PATH_SEPARATOR, (string) getenv('PATH'))),
            ['/opt/homebrew/opt/mysql-client/bin', '/usr/local/opt/mysql-client/bin', '/opt/homebrew/bin', '/usr/local/bin', '/usr/local/mysql/bin', '/usr/bin']
        );

        foreach ($dirs as $dir) {
            $path = rtrim($dir, '/').'/'.$name;

            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @param  bool  $consistent  true: tek işlemde tutarlı kopya (RELOAD izni gerekebilir); false: tabloları kısa süre kilitleyerek (ek izin gerekmez).
     * @param  bool  $gtidOff  GTID bilgisi yazılmasın (GTID açık sunucularda ek izin gerektirmesin). MariaDB bu seçeneği bilmez.
     * @return list<string>
     */
    public function dumpCommand(array $c, ?string $binary = null, bool $consistent = true, bool $gtidOff = true): array
    {
        return array_merge(
            [$binary ?? 'mysqldump'],
            $consistent ? ['--single-transaction', '--quick'] : ['--lock-tables', '--quick'],
            $gtidOff ? ['--set-gtid-purged=OFF'] : [],
            ['--triggers', '--no-tablespaces', '--default-character-set=utf8mb4'],
            $this->connectionArgs($c),
            [$c['database']]
        );
    }

    /** @return list<string> */
    public function restoreCommand(array $c, ?string $binary = null): array
    {
        return array_merge(
            [$binary ?? 'mysql', '--default-character-set=utf8mb4'],
            $this->connectionArgs($c),
            [$c['database']]
        );
    }

    /** @return list<string> */
    private function connectionArgs(array $c): array
    {
        return array_values(array_filter([
            $c['socket'] !== null ? '--socket='.$c['socket'] : '--host='.$c['host'],
            $c['socket'] === null ? '--port='.$c['port'] : null,
            '--user='.$c['username'],
        ]));
    }

    public function fileName(): string
    {
        return 'park-yonetim-'.now()->format('Ymd-His').'.sql.gz';
    }

    /** @return array{path: string, bytes: int} */
    public function backup(?string $database = null): array
    {
        $binary = $this->binary('mysqldump')
            ?? throw new RuntimeException('mysqldump bulunamadı. macOS: "brew install mysql-client" ve PATH\'e ekleyin.');

        File::ensureDirectoryExists($this->directory(), 0700);

        $c = $this->connection($database);
        $path = $this->directory().'/'.$this->fileName();
        $temp = $path.'.part';
        $gtidOff = ! $this->isMariaDb($binary);

        $error = '';

        // 1) Tek işlemde tutarlı kopya. 2) RELOAD izni yoksa tabloları kısa süre kilitleyen yöntem.
        foreach ([true, false] as $consistent) {
            $error = $this->runDump($binary, $c, $temp, $consistent, $gtidOff);

            if ($error === null) {
                rename($temp, $path);
                @chmod($path, 0600);

                return ['path' => $path, 'bytes' => (int) filesize($path)];
            }

            if (! $this->isPrivilegeError($error)) {
                break;
            }
        }

        throw new RuntimeException('mysqldump başarısız: '.$error);
    }

    /** @return string|null Hata metni; null: başarılı. */
    private function runDump(string $binary, array $c, string $temp, bool $consistent, bool $gtidOff): ?string
    {
        $gz = gzopen($temp, 'wb6');
        $process = new Process($this->dumpCommand($c, $binary, $consistent, $gtidOff), null, ['MYSQL_PWD' => $c['password']], null, 900);

        $process->run(function ($type, $buffer) use ($gz) {
            if ($type === Process::OUT) {
                gzwrite($gz, $buffer);
            }
        });

        gzclose($gz);

        if ($process->isSuccessful()) {
            return null;
        }

        @unlink($temp);

        return trim($process->getErrorOutput()) ?: 'bilinmeyen hata';
    }

    private function isPrivilegeError(string $error): bool
    {
        $lower = strtolower($error);

        return str_contains($lower, 'reload') || str_contains($lower, 'flush_tables') || str_contains($error, '(1227)');
    }

    private function isMariaDb(string $binary): bool
    {
        try {
            $process = new Process([$binary, '--version']);
            $process->run();

            return str_contains(strtolower($process->getOutput()), 'mariadb');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Yedek eksiksiz mi? mysqldump tamamlanınca son satırlara "Dump completed" yazar. */
    public function verify(string $path): bool
    {
        $gz = @gzopen($path, 'rb');

        if ($gz === false) {
            return false;
        }

        $tail = '';

        while (! gzeof($gz)) {
            $chunk = gzread($gz, 65536);

            if ($chunk === false) {
                gzclose($gz);

                return false;
            }

            $tail = substr($tail.$chunk, -1024);
        }

        gzclose($gz);

        return str_contains($tail, '-- Dump completed');
    }

    /** @return list<string> Yeniden eskiye sıralı yedek dosyaları. */
    public function files(): array
    {
        $files = glob($this->directory().'/park-yonetim-*.sql.gz') ?: [];

        rsort($files);

        return $files;
    }

    /** En yeni $keep yedek dışındakileri siler. @return list<string> Silinenler. */
    public function retain(int $keep): array
    {
        $deleted = [];

        foreach (array_slice($this->files(), max(1, $keep)) as $file) {
            if (@unlink($file)) {
                $deleted[] = $file;
            }
        }

        return $deleted;
    }

    public function restore(string $path, ?string $database = null): void
    {
        $binary = $this->binary('mysql')
            ?? throw new RuntimeException('mysql istemcisi bulunamadı. macOS: "brew install mysql-client" ve PATH\'e ekleyin.');

        $c = $this->connection($database);
        $input = new InputStream;
        $process = new Process($this->restoreCommand($c, $binary), null, ['MYSQL_PWD' => $c['password']], $input, 1800);
        $process->start();

        $gz = gzopen($path, 'rb');

        while (! gzeof($gz)) {
            $chunk = gzread($gz, 1 << 20);

            if ($chunk === false) {
                break;
            }

            $input->write($chunk);
        }

        gzclose($gz);
        $input->close();
        $process->wait();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Geri yükleme başarısız: '.trim($process->getErrorOutput()));
        }
    }
}
