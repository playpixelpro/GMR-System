<?php

use App\Models\SecuritySetting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Activity logs are retained for one month only.
Schedule::command('activity-logs:prune')->daily();

// Database-only automated backup to IDrive e2 (runs only when configured and enabled).
$backupFrequency = SecuritySetting::DEFAULT_BACKUP_FREQUENCY;
$backupTime = SecuritySetting::DEFAULT_BACKUP_TIME;

try {
    $securitySetting = SecuritySetting::current();
    if ($securitySetting) {
        $candidateFrequency = $securitySetting->idrive_schedule_frequency;
        if (in_array($candidateFrequency, SecuritySetting::BACKUP_FREQUENCIES, true)) {
            $backupFrequency = $candidateFrequency;
        }

        $candidateTime = (string) ($securitySetting->idrive_schedule_time ?? '');
        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $candidateTime)) {
            $backupTime = $candidateTime;
        }
    }
} catch (Throwable) {
    // Allow Artisan commands to bootstrap before migrations or DB connectivity exist.
}

$backupEvent = Schedule::command('db:backup-idrive')
    ->timezone('Asia/Manila')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->environments(['production']);

match ($backupFrequency) {
    'hourly' => $backupEvent->hourly(),
    'weekly' => $backupEvent->weeklyOn(0, $backupTime),
    default => $backupEvent->dailyAt($backupTime),
};
