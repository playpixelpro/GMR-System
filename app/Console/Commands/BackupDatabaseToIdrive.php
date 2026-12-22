<?php

namespace App\Console\Commands;

use App\Services\IdriveBackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('db:backup-idrive {--force : Run even if the automated backup toggle is disabled}')]
#[Description('Create a gzipped database-only backup and upload it to IDrive e2')]
class BackupDatabaseToIdrive extends Command
{
    public function handle(IdriveBackupService $backupService): int
    {
        $result = $backupService->backupDatabase(force: (bool) $this->option('force'));

        if ($result['skipped'] ?? false) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        if ($result['ok']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->error($result['message']);

        return self::FAILURE;
    }
}
