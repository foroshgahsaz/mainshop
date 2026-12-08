<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;

class DatabaseRestoreService
{
    public function __construct(
        protected DatabaseBackupService $backups,
    ) {}

    public function restoreFromPath(string $absolutePath, ?int $actorUserId = null): void
    {
        $absolutePath = $this->assertRestorableArchive($absolutePath);

        $timeout = max(60, (int) config('backup.database.restore_timeout', 3600));
        $lock = Cache::lock('shop-database-restore', $timeout);

        if (! $lock->get()) {
            throw new RuntimeException('یک عملیات بازیابی دیگر در حال اجراست. چند دقیقه صبر کنید.');
        }

        try {
            Log::info('database_restore.start', [
                'actor_user_id' => $actorUserId,
                'source_basename' => basename($absolutePath),
            ]);

            $preRestorePath = $this->backups->createWithKind(DatabaseBackupService::KIND_PRE_RESTORE);

            Log::info('database_restore.pre_restore_created', [
                'basename' => basename($preRestorePath),
            ]);

            Artisan::call('down', ['--retry' => 60]);

            try {
                $this->performRestore($absolutePath);
                Artisan::call('shop:deploy-recover');
            } finally {
                Artisan::call('up');
            }

            Log::info('database_restore.completed', [
                'actor_user_id' => $actorUserId,
                'source_basename' => basename($absolutePath),
            ]);
        } finally {
            $lock->release();
        }
    }

    public function assertRestorableArchive(string $path): string
    {
        $path = realpath($path) ?: $path;
        $this->backups->assertGzipArchive($path);

        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver");
        $basename = basename($path);

        $expectsSqlGz = in_array($driver, ['mysql', 'mariadb'], true);
        $expectsSqliteGz = $driver === 'sqlite';

        if ($expectsSqlGz && ! str_ends_with($basename, '.sql.gz')) {
            throw new RuntimeException('برای دیتابیس MySQL فقط فایل‌های با پسوند sql.gz قابل بازیابی هستند.');
        }

        if ($expectsSqliteGz && ! str_ends_with($basename, '.sqlite.gz')) {
            throw new RuntimeException('برای دیتابیس SQLite فقط فایل‌های با پسوند sqlite.gz قابل بازیابی هستند.');
        }

        $minBytes = 32;
        $size = filesize($path);
        if ($size === false || $size < $minBytes) {
            throw new RuntimeException('فایل بک‌آپ خیلی کوچک است یا خالی است.');
        }

        return $path;
    }

    protected function performRestore(string $absolutePath): void
    {
        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver");

        match ($driver) {
            'mysql', 'mariadb' => $this->restoreMysql($connection, $absolutePath),
            'sqlite' => $this->restoreSqlite($connection, $absolutePath),
            default => throw new RuntimeException("بازیابی برای درایور «{$driver}» پشتیبانی نمی‌شود."),
        };
    }

    protected function restoreMysql(string $connection, string $gzipPath): void
    {
        $binary = $this->resolveMysqlBinary();
        if ($binary === null) {
            throw new RuntimeException(
                'دستور mysql روی سرور پیدا نشد. مسیر را در DB_BACKUP_MYSQL_PATH تنظیم کنید یا mysql-client نصب کنید.'
            );
        }

        $config = Config::get("database.connections.{$connection}");
        $database = (string) ($config['database'] ?? '');
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (string) ($config['port'] ?? '3306');
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');
        $socket = (string) ($config['unix_socket'] ?? '');

        $mysqlParts = [
            escapeshellarg($binary),
            '--default-character-set=utf8mb4',
        ];

        if ($socket !== '') {
            $mysqlParts[] = '--socket='.escapeshellarg($socket);
        } else {
            $mysqlParts[] = '--host='.escapeshellarg($host);
            $mysqlParts[] = '--port='.escapeshellarg($port);
        }

        $mysqlParts[] = '--user='.escapeshellarg($username);
        $mysqlParts[] = escapeshellarg($database);

        $shell = 'gunzip -c '.escapeshellarg($gzipPath).' | '.implode(' ', $mysqlParts);

        $process = Process::fromShellCommandline($shell, null, [
            'MYSQL_PWD' => $password,
        ]);
        $process->setTimeout(max(60, (int) config('backup.database.restore_timeout', 3600)));
        $process->run();

        if (! $process->isSuccessful()) {
            $detail = trim($process->getErrorOutput()."\n".$process->getOutput());
            if ($detail === '') {
                $detail = 'کد خروج: '.$process->getExitCode();
            }

            throw new RuntimeException('بازیابی MySQL ناموفق بود: '.$detail);
        }
    }

    protected function restoreSqlite(string $connection, string $gzipPath): void
    {
        $databasePath = (string) config("database.connections.{$connection}.database");
        if ($databasePath === '') {
            throw new RuntimeException('مسیر فایل SQLite مشخص نیست.');
        }

        $gz = file_get_contents($gzipPath);
        if ($gz === false) {
            throw new RuntimeException('خواندن فایل بک‌آپ SQLite ناموفق بود.');
        }

        $contents = gzdecode($gz);
        if ($contents === false) {
            throw new RuntimeException('باز کردن فشرده‌سازی بک‌آپ SQLite ناموفق بود.');
        }

        $directory = dirname($databasePath);
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('پوشهٔ دیتابیس SQLite قابل ایجاد نیست.');
        }

        $tempPath = $databasePath.'.restore-'.uniqid('', true);
        if (file_put_contents($tempPath, $contents) === false) {
            throw new RuntimeException('نوشتن فایل موقت SQLite ناموفق بود.');
        }

        if (! @rename($tempPath, $databasePath)) {
            if (! @copy($tempPath, $databasePath)) {
                @unlink($tempPath);

                throw new RuntimeException('جایگزینی فایل SQLite ناموفق بود.');
            }
            @unlink($tempPath);
        }

        DB::purge($connection);
    }

    protected function resolveMysqlBinary(): ?string
    {
        $candidates = array_values(array_filter([
            (string) config('backup.database.mysql_path'),
            'mysql',
            'mariadb',
            '/usr/bin/mysql',
            '/usr/bin/mariadb',
        ]));

        foreach ($candidates as $candidate) {
            if (str_contains($candidate, '/')) {
                if (is_executable($candidate)) {
                    return $candidate;
                }

                continue;
            }

            $process = new Process(['sh', '-c', 'command -v '.escapeshellarg($candidate).' 2>/dev/null']);
            $process->run();
            if ($process->isSuccessful() && trim($process->getOutput()) !== '') {
                return $candidate;
            }
        }

        return null;
    }
}