<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class SecuritySetting extends Model
{
    public const BACKUP_FREQUENCIES = ['hourly', 'daily', 'weekly'];

    public const DEFAULT_BACKUP_PREFIX = 'db-backups';

    public const DEFAULT_BACKUP_RETENTION_DAYS = 30;

    public const DEFAULT_BACKUP_FREQUENCY = 'daily';

    public const DEFAULT_BACKUP_TIME = '02:00';

    protected $fillable = [
        'turnstile_enabled',
        'turnstile_site_key',
        'turnstile_secret_key',
        'turnstile_hostnames',
        'idrive_enabled',
        'idrive_access_key_id',
        'idrive_secret_access_key',
        'idrive_endpoint',
        'idrive_region',
        'idrive_bucket',
        'idrive_prefix',
        'idrive_use_path_style',
        'idrive_retention_days',
        'idrive_schedule_frequency',
        'idrive_schedule_time',
        'idrive_last_backup_at',
        'idrive_last_backup_status',
        'idrive_last_backup_message',
        'idrive_last_backup_file',
        'updated_by',
    ];

    protected $hidden = [
        'turnstile_secret_key',
        'idrive_access_key_id',
        'idrive_secret_access_key',
    ];

    protected function casts(): array
    {
        return [
            'turnstile_enabled' => 'boolean',
            'turnstile_secret_key' => 'encrypted',
            'idrive_enabled' => 'boolean',
            'idrive_access_key_id' => 'encrypted',
            'idrive_secret_access_key' => 'encrypted',
            'idrive_use_path_style' => 'boolean',
            'idrive_retention_days' => 'integer',
            'idrive_last_backup_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): ?self
    {
        if (! Schema::hasTable((new static)->getTable())) {
            return null;
        }

        return static::query()->orderBy('id')->first();
    }

    public function hasSecretKey(): bool
    {
        return filled($this->turnstile_secret_key);
    }

    public function hasIdriveAccessKey(): bool
    {
        return filled($this->idrive_access_key_id);
    }

    public function hasIdriveSecretKey(): bool
    {
        return filled($this->idrive_secret_access_key);
    }

    public function normalizedBackupPrefix(): string
    {
        $prefix = trim((string) ($this->idrive_prefix ?? self::DEFAULT_BACKUP_PREFIX));
        $prefix = trim($prefix, "/\\ \t\n\r\0\x0B");

        return $prefix !== '' ? $prefix : self::DEFAULT_BACKUP_PREFIX;
    }

    /**
     * @return list<string>
     */
    public function allowedHostnames(): array
    {
        return static::parseHostnames($this->turnstile_hostnames);
    }

    /**
     * @return list<string>
     */
    public static function parseHostnames(?string $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
        $hostnames = [];

        foreach ($parts as $part) {
            $normalized = strtolower(trim($part));
            if ($normalized === '') {
                continue;
            }

            if (str_contains($normalized, '://')) {
                $parsed = parse_url($normalized, PHP_URL_HOST);
                $normalized = is_string($parsed) ? strtolower($parsed) : $normalized;
            } else {
                $normalized = explode('/', $normalized, 2)[0];
            }

            if ($normalized !== '') {
                $hostnames[] = $normalized;
            }
        }

        return array_values(array_unique($hostnames));
    }

    public function isTurnstileConfigured(): bool
    {
        return filled($this->turnstile_site_key)
            && $this->hasSecretKey()
            && $this->allowedHostnames() !== [];
    }

    public function isTurnstileActive(): bool
    {
        return $this->turnstile_enabled && $this->isTurnstileConfigured();
    }

    public function isIdriveConfigured(): bool
    {
        return $this->hasIdriveAccessKey()
            && $this->hasIdriveSecretKey()
            && filled($this->idrive_endpoint)
            && filled($this->idrive_region)
            && filled($this->idrive_bucket);
    }

    public function isIdriveActive(): bool
    {
        return $this->idrive_enabled && $this->isIdriveConfigured();
    }
}
