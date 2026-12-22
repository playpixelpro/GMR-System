<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class IdriveBackupService
{
    public function buildDisk(SecuritySetting $setting): Filesystem
    {
        return Storage::build([
            'driver' => 's3',
            'key' => (string) $setting->idrive_access_key_id,
            'secret' => (string) $setting->idrive_secret_access_key,
            'region' => (string) $setting->idrive_region,
            'bucket' => (string) $setting->idrive_bucket,
            'endpoint' => rtrim((string) $setting->idrive_endpoint, '/'),
            'use_path_style_endpoint' => (bool) $setting->idrive_use_path_style,
            'throw' => true,
            'http' => [
                'connect_timeout' => 10,
                'timeout' => 120,
            ],
        ]);
    }

    /**
     * Test bucket credentials and write/delete permissions without touching DB data.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(SecuritySetting $setting, ?Filesystem $disk = null): array
    {
        if (! $setting->isIdriveConfigured()) {
            return [
                'ok' => false,
                'message' => 'Complete Access Key ID, Secret Access Key, Endpoint, Region, and Bucket before testing the connection.',
            ];
        }

        $disk ??= $this->buildDisk($setting);
        $probePath = $setting->normalizedBackupPrefix().'/.connection-test-'.Str::uuid().'.txt';
        $uploaded = false;

        try {
            $disk->put($probePath, 'idrive-e2-health-check');
            $uploaded = true;

            return [
                'ok' => true,
                'message' => 'Connection succeeded. IDrive e2 bucket accepted write and delete checks.',
            ];
        } catch (Throwable $exception) {
            Log::warning('IDrive e2 connection test failed.', [
                'exception' => $exception::class,
                'message' => $this->sanitizeMessage($exception->getMessage(), $setting),
            ]);

            return [
                'ok' => false,
                'message' => 'Connection failed: '.$this->sanitizeMessage($exception->getMessage(), $setting),
            ];
        } finally {
            if ($uploaded) {
                try {
                    $disk->delete($probePath);
                } catch (Throwable) {
                    // Best-effort cleanup of the temporary probe file.
                }
            }
        }
    }

    /**
     * Dump the database only, gzip it, upload to IDrive e2, and prune expired backups.
     *
     * @return array{ok: bool, skipped?: bool, message: string, file?: string, size_bytes?: int, pruned?: int}
     */
    public function backupDatabase(
        ?SecuritySetting $setting = null,
        ?int $actorId = null,
        ?string $actorRole = null,
        ?string $ipAddress = null,
        bool $force = false,
        ?Filesystem $disk = null,
    ): array {
        $setting ??= SecuritySetting::current();

        if (! $setting || ! $setting->isIdriveConfigured()) {
            return [
                'ok' => true,
                'skipped' => true,
                'message' => 'IDrive e2 backup is not configured yet. Skipped.',
            ];
        }

        if (! $force && ! $setting->isIdriveActive()) {
            return [
                'ok' => true,
                'skipped' => true,
                'message' => 'IDrive e2 automated backups are disabled. Skipped.',
            ];
        }

        $disk ??= $this->buildDisk($setting);
        $prefix = $setting->normalizedBackupPrefix();
        $appSlug = Str::slug((string) config('app.name', 'laravel')) ?: 'laravel';
        $timestamp = now('Asia/Manila')->format('Y-m-d_H-i-s');
        $filename = "{$appSlug}-{$timestamp}.sql.gz";
        $remotePath = "{$prefix}/{$filename}";

        $tempDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($tempDir);
        $localPath = $tempDir.DIRECTORY_SEPARATOR.'tmp-'.Str::uuid().'-'.$filename;

        try {
            $this->createGzippedDump($localPath);

            if (! is_file($localPath) || filesize($localPath) === 0) {
                throw new RuntimeException('Generated database backup file is empty.');
            }

            $sizeBytes = (int) filesize($localPath);
            $stream = fopen($localPath, 'rb');

            if ($stream === false) {
                throw new RuntimeException('Unable to open temporary backup file for upload.');
            }

            try {
                $disk->writeStream($remotePath, $stream);
            } finally {
                fclose($stream);
            }

            $pruned = $this->pruneExpiredBackups(
                $disk,
                $prefix,
                max(0, (int) $setting->idrive_retention_days),
                $remotePath,
            );

            $sizeLabel = $this->formatBytes($sizeBytes);
            $message = "Database backup uploaded ({$sizeLabel})".($pruned > 0 ? " and pruned {$pruned} expired file(s)." : '.');

            $setting->forceFill([
                'idrive_last_backup_at' => now(),
                'idrive_last_backup_status' => 'success',
                'idrive_last_backup_message' => $message,
                'idrive_last_backup_file' => $remotePath,
            ])->save();

            AuditLog::create([
                'module' => 'settings',
                'action' => 'DATABASE_BACKUP_COMPLETED',
                'description' => $message,
                'ip_address' => $ipAddress,
                'user_id' => $actorId,
                'role' => $actorRole,
                'metadata' => [
                    'file' => $remotePath,
                    'size_bytes' => $sizeBytes,
                    'pruned' => $pruned,
                    'manual' => $force,
                ],
            ]);

            return [
                'ok' => true,
                'message' => $message,
                'file' => $remotePath,
                'size_bytes' => $sizeBytes,
                'pruned' => $pruned,
            ];
        } catch (Throwable $exception) {
            $safeMessage = $this->sanitizeMessage($exception->getMessage(), $setting);

            Log::error('IDrive e2 database backup failed.', [
                'exception' => $exception::class,
                'message' => $safeMessage,
            ]);

            $setting->forceFill([
                'idrive_last_backup_at' => now(),
                'idrive_last_backup_status' => 'failed',
                'idrive_last_backup_message' => $safeMessage,
            ])->save();

            AuditLog::create([
                'module' => 'settings',
                'action' => 'DATABASE_BACKUP_FAILED',
                'description' => 'Database backup to IDrive e2 failed.',
                'ip_address' => $ipAddress,
                'user_id' => $actorId,
                'role' => $actorRole,
                'metadata' => [
                    'error' => Str::limit($safeMessage, 500),
                    'manual' => $force,
                ],
            ]);

            return [
                'ok' => false,
                'message' => 'Backup failed: '.$safeMessage,
            ];
        } finally {
            if (is_file($localPath)) {
                @unlink($localPath);
            }
        }
    }

    private function createGzippedDump(string $outputPath): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->dumpMySql($connection->getConfig(), $outputPath);

            return;
        }

        if ($driver === 'sqlite') {
            $this->dumpSqlite($connection->getDatabaseName(), $outputPath);

            return;
        }

        throw new RuntimeException("Unsupported database driver for backup: {$driver}");
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function dumpMySql(array $config, string $outputPath): void
    {
        $database = (string) ($config['database'] ?? '');
        if ($database === '') {
            throw new RuntimeException('Database name is not configured.');
        }

        $defaultsFile = tempnam(sys_get_temp_dir(), 'gmr_my_');
        if ($defaultsFile === false) {
            throw new RuntimeException('Unable to create temporary MySQL options file.');
        }

        $gz = null;

        try {
            @chmod($defaultsFile, 0600);

            $lines = ['[client]'];
            $lines[] = 'user="'.$this->escapeMySqlOption((string) ($config['username'] ?? '')).'"';
            $lines[] = 'password="'.$this->escapeMySqlOption((string) ($config['password'] ?? '')).'"';

            if (! empty($config['unix_socket'])) {
                $lines[] = 'socket="'.$this->escapeMySqlOption((string) $config['unix_socket']).'"';
            } else {
                $host = is_array($config['host'] ?? null)
                    ? (string) reset($config['host'])
                    : (string) ($config['host'] ?? '127.0.0.1');
                $port = (string) ($config['port'] ?? 3306);
                $lines[] = 'host="'.$this->escapeMySqlOption($host).'"';
                $lines[] = 'port='.$port;
            }

            file_put_contents($defaultsFile, implode("\n", $lines)."\n");

            $gz = gzopen($outputPath, 'wb9');
            if ($gz === false) {
                throw new RuntimeException('Unable to open gzip output file.');
            }

            $process = new Process([
                'mysqldump',
                "--defaults-extra-file={$defaultsFile}",
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--no-tablespaces',
                $database,
            ]);
            $process->setTimeout(300);

            $stderrBuffer = '';
            $exitCode = $process->run(function (string $type, string $buffer) use ($gz, &$stderrBuffer): void {
                if ($type === Process::OUT) {
                    gzwrite($gz, $buffer);
                } elseif (strlen($stderrBuffer) < 2000) {
                    $stderrBuffer .= $buffer;
                }
            });

            gzclose($gz);
            $gz = null;

            if ($exitCode !== 0) {
                $error = trim($stderrBuffer) !== '' ? trim($stderrBuffer) : "mysqldump exited with status {$exitCode}.";
                throw new RuntimeException($error);
            }
        } finally {
            if (is_resource($gz)) {
                gzclose($gz);
            }

            if (is_file($defaultsFile)) {
                @unlink($defaultsFile);
            }
        }
    }

    private function dumpSqlite(string $databasePath, string $outputPath): void
    {
        $gz = gzopen($outputPath, 'wb9');
        if ($gz === false) {
            throw new RuntimeException('Unable to open gzip output file.');
        }

        try {
            if ($databasePath !== ':memory:' && is_file($databasePath)) {
                $source = fopen($databasePath, 'rb');
                if ($source === false) {
                    throw new RuntimeException('Unable to read SQLite database file.');
                }

                try {
                    while (! feof($source)) {
                        $chunk = fread($source, 65536);
                        if ($chunk !== false && $chunk !== '') {
                            gzwrite($gz, $chunk);
                        }
                    }
                } finally {
                    fclose($source);
                }

                return;
            }

            // Fallback for SQLite :memory: databases (used in automated tests).
            $tables = DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' AND sql IS NOT NULL");
            gzwrite($gz, "-- SQLite database backup\n");
            foreach ($tables as $table) {
                gzwrite($gz, $table->sql.";\n");
            }
        } finally {
            gzclose($gz);
        }
    }

    private function pruneExpiredBackups(
        Filesystem $disk,
        string $prefix,
        int $retentionDays,
        string $currentFile,
    ): int {
        if ($retentionDays <= 0) {
            return 0;
        }

        $cutoff = now()->subDays($retentionDays)->getTimestamp();
        $pruned = 0;

        try {
            foreach ($disk->files($prefix) as $file) {
                if ($file === $currentFile || ! str_ends_with($file, '.sql.gz')) {
                    continue;
                }

                if ($disk->lastModified($file) < $cutoff) {
                    $disk->delete($file);
                    $pruned++;
                }
            }
        } catch (Throwable $exception) {
            Log::warning('IDrive e2 backup retention cleanup failed.', [
                'exception' => $exception::class,
            ]);
        }

        return $pruned;
    }

    private function escapeMySqlOption(string $value): string
    {
        return str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $value);
    }

    private function sanitizeMessage(string $message, SecuritySetting $setting): string
    {
        $secrets = array_filter([
            (string) $setting->idrive_access_key_id,
            (string) $setting->idrive_secret_access_key,
            (string) (DB::connection()->getConfig()['password'] ?? ''),
        ], fn (string $value): bool => $value !== '');

        $sanitized = $message;
        foreach ($secrets as $secret) {
            $sanitized = str_replace($secret, '[REDACTED]', $sanitized);
        }

        return Str::limit(trim($sanitized) !== '' ? trim($sanitized) : 'Unexpected storage error.', 400);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $value = $bytes / 1024;

        foreach ($units as $unit) {
            if ($value < 1024 || $unit === 'TB') {
                return number_format($value, 2)." {$unit}";
            }
            $value /= 1024;
        }

        return number_format($value, 2).' TB';
    }
}
