<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Services\IdriveBackupService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class IdriveBackupTest extends TestCase
{
    use RefreshDatabase;

    private const ACCESS_KEY = 'IDRIVE_TEST_ACCESS_KEY_123';

    private const SECRET_KEY = 'IDRIVE_TEST_SECRET_KEY_456';

    private const ENDPOINT = 'https://test.idrivee2-1.com';

    public function test_only_administrator_can_manage_idrive_backup_settings(): void
    {
        $rmec = User::factory()->create([
            'role' => 'RMEC',
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $this->actingAs($rmec)->put(route('settings.security.backup.update'), [])->assertForbidden();
        $this->actingAs($rmec)->post(route('settings.security.backup.test'))->assertForbidden();
        $this->actingAs($rmec)->post(route('settings.security.backup.run'))->assertForbidden();

        $admin = $this->createAdmin();
        $this->actingAs($admin)
            ->get(route('settings.security'))
            ->assertOk()
            ->assertSee('IDrive e2 Automated Database Backup')
            ->assertSee('Save Backup Settings');
    }

    public function test_admin_can_save_encrypted_idrive_credentials_without_affecting_turnstile(): void
    {
        $admin = $this->createAdmin();
        SecuritySetting::create([
            'turnstile_enabled' => true,
            'turnstile_site_key' => '0x4AAAAAAATURNSTILE',
            'turnstile_secret_key' => 'turnstile-secret',
            'turnstile_hostnames' => 'gmr.nfa12.top',
        ]);

        $this->actingAs($admin)
            ->put(route('settings.security.backup.update'), [
                'idrive_enabled' => '1',
                'idrive_access_key_id' => self::ACCESS_KEY,
                'idrive_secret_access_key' => self::SECRET_KEY,
                'idrive_endpoint' => self::ENDPOINT.'/',
                'idrive_region' => 'US-East-1',
                'idrive_bucket' => 'gmr-backups',
                'idrive_prefix' => '/db-backups/',
                'idrive_use_path_style' => '1',
                'idrive_retention_days' => 30,
                'idrive_schedule_frequency' => 'daily',
                'idrive_schedule_time' => '02:00',
            ])
            ->assertSessionHasNoErrors();

        $setting = SecuritySetting::current();
        $this->assertNotNull($setting);
        $this->assertTrue($setting->isTurnstileActive());
        $this->assertSame('0x4AAAAAAATURNSTILE', $setting->turnstile_site_key);

        $this->assertTrue($setting->isIdriveActive());
        $this->assertSame(self::ACCESS_KEY, $setting->idrive_access_key_id);
        $this->assertSame(self::SECRET_KEY, $setting->idrive_secret_access_key);
        $this->assertSame(self::ENDPOINT, $setting->idrive_endpoint);
        $this->assertSame('us-east-1', $setting->idrive_region);
        $this->assertSame('gmr-backups', $setting->idrive_bucket);
        $this->assertSame('db-backups', $setting->idrive_prefix);

        $raw = DB::table('security_settings')->where('id', $setting->id)->first();
        $this->assertNotSame(self::ACCESS_KEY, $raw->idrive_access_key_id);
        $this->assertNotSame(self::SECRET_KEY, $raw->idrive_secret_access_key);

        $this->actingAs($admin)
            ->get(route('settings.security'))
            ->assertOk()
            ->assertSee('Test Connection')
            ->assertSee('Run Backup Now')
            ->assertDontSee(self::ACCESS_KEY)
            ->assertDontSee(self::SECRET_KEY);

        $audit = AuditLog::query()->where('action', 'IDRIVE_SETTINGS_UPDATED')->latest('id')->first();
        $this->assertNotNull($audit);
        $metadataJson = (string) json_encode($audit->metadata);
        $this->assertStringNotContainsString(self::ACCESS_KEY, $metadataJson);
        $this->assertStringNotContainsString(self::SECRET_KEY, $metadataJson);
    }

    public function test_enabling_idrive_requires_credentials_and_https_in_production(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->put(route('settings.security.backup.update'), [
                'idrive_enabled' => '1',
                'idrive_prefix' => 'db-backups',
                'idrive_retention_days' => 30,
                'idrive_schedule_frequency' => 'daily',
                'idrive_schedule_time' => '02:00',
            ])
            ->assertSessionHasErrors(['idrive_enabled']);

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->actingAs($admin)
                ->withoutMiddleware(PreventRequestForgery::class)
                ->put(route('settings.security.backup.update'), [
                    'idrive_enabled' => '1',
                    'idrive_access_key_id' => self::ACCESS_KEY,
                    'idrive_secret_access_key' => self::SECRET_KEY,
                    'idrive_endpoint' => 'http://insecure.idrivee2.com',
                    'idrive_region' => 'us-east-1',
                    'idrive_bucket' => 'gmr-backups',
                    'idrive_retention_days' => 30,
                    'idrive_schedule_frequency' => 'daily',
                    'idrive_schedule_time' => '02:00',
                ])
                ->assertSessionHasErrors(['idrive_endpoint']);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_backup_command_skips_gracefully_when_unconfigured_or_disabled(): void
    {
        $this->assertSame(0, Artisan::call('db:backup-idrive'));
        $this->assertStringContainsString('not configured', Artisan::output());

        $this->configureIdrive(enabled: false);
        $this->assertSame(0, Artisan::call('db:backup-idrive'));
        $this->assertStringContainsString('disabled', Artisan::output());
    }

    public function test_backup_uploads_gzipped_database_dump_and_prunes_expired_files(): void
    {
        $setting = $this->configureIdrive();
        $fakeDisk = Storage::fake('idrive-test');

        $oldBackup = 'db-backups/old-backup.sql.gz';
        $unrelatedFile = 'other-folder/keep-me.sql.gz';
        $fakeDisk->put($oldBackup, 'old');
        $fakeDisk->put($unrelatedFile, 'keep');
        touch($fakeDisk->path($oldBackup), now()->subDays(45)->getTimestamp());
        touch($fakeDisk->path($unrelatedFile), now()->subDays(45)->getTimestamp());

        $service = new IdriveBackupService;
        $result = $service->backupDatabase(setting: $setting, disk: $fakeDisk);

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['pruned']);
        $this->assertStringStartsWith('db-backups/', $result['file']);
        $this->assertStringEndsWith('.sql.gz', $result['file']);

        $fakeDisk->assertExists($result['file']);
        $fakeDisk->assertMissing($oldBackup);
        $fakeDisk->assertExists($unrelatedFile);

        $decoded = gzdecode($fakeDisk->get($result['file']));
        $this->assertIsString($decoded);
        $this->assertStringContainsString('security_settings', $decoded);

        $setting->refresh();
        $this->assertSame('success', $setting->idrive_last_backup_status);
        $this->assertSame($result['file'], $setting->idrive_last_backup_file);
        $this->assertDatabaseHas('audit_logs', ['action' => 'DATABASE_BACKUP_COMPLETED']);
    }

    public function test_connection_probe_writes_and_deletes_temporary_object(): void
    {
        $setting = $this->configureIdrive();
        $fakeDisk = Storage::fake('idrive-test');

        $result = (new IdriveBackupService)->testConnection($setting, $fakeDisk);

        $this->assertTrue($result['ok']);
        $this->assertSame([], $fakeDisk->allFiles());
    }

    public function test_backup_failure_sanitizes_credentials_in_status_and_audit_log(): void
    {
        $setting = $this->configureIdrive();
        $failingDisk = $this->mock(Filesystem::class);
        $failingDisk->shouldReceive('writeStream')
            ->once()
            ->andThrow(new RuntimeException('Auth failed for key '.self::ACCESS_KEY.' and secret '.self::SECRET_KEY));

        $result = (new IdriveBackupService)->backupDatabase(setting: $setting, disk: $failingDisk);

        $this->assertFalse($result['ok']);
        $this->assertStringNotContainsString(self::ACCESS_KEY, $result['message']);
        $this->assertStringNotContainsString(self::SECRET_KEY, $result['message']);
        $this->assertStringContainsString('[REDACTED]', $result['message']);

        $setting->refresh();
        $this->assertSame('failed', $setting->idrive_last_backup_status);
        $this->assertStringNotContainsString(self::SECRET_KEY, (string) $setting->idrive_last_backup_message);

        $audit = AuditLog::query()->where('action', 'DATABASE_BACKUP_FAILED')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString(self::SECRET_KEY, json_encode($audit->metadata));
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => 'ADMINISTRATOR',
            'must_change_password' => false,
            'is_active' => true,
        ]);
    }

    private function configureIdrive(bool $enabled = true): SecuritySetting
    {
        return SecuritySetting::create([
            'idrive_enabled' => $enabled,
            'idrive_access_key_id' => self::ACCESS_KEY,
            'idrive_secret_access_key' => self::SECRET_KEY,
            'idrive_endpoint' => self::ENDPOINT,
            'idrive_region' => 'us-east-1',
            'idrive_bucket' => 'gmr-backups',
            'idrive_prefix' => 'db-backups',
            'idrive_use_path_style' => true,
            'idrive_retention_days' => 30,
            'idrive_schedule_frequency' => 'daily',
            'idrive_schedule_time' => '02:00',
        ]);
    }
}
