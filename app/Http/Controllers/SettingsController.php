<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Services\IdriveBackupService;
use App\Support\AuthThrottle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
    public function blockedIps(AuthThrottle $throttle): View
    {
        return view('settings.blocked-ips', [
            'blocks' => $throttle->blockedIps(),
        ]);
    }

    public function unlockIp(Request $request, AuthThrottle $throttle, string $ip): RedirectResponse
    {
        $throttle->clear($ip);

        AuditLog::create([
            'module' => 'settings',
            'action' => 'IP_UNLOCKED',
            'description' => "IP address {$ip} unlocked",
            'ip_address' => $request->ip(),
            'metadata' => [
                'ip_address' => $ip,
                'unlocked_by' => $request->user()?->id,
            ],
        ]);

        return back()->with('status', "IP address {$ip} has been unlocked.");
    }

    public function activityLogs(Request $request): View
    {
        $logs = $this->filteredQuery($request)
            ->with(['user', 'branch'])
            ->orderByDesc('created_at')
            ->paginate(50)
            ->withQueryString();

        return view('settings.activity-logs', [
            'logs' => $logs,
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'modules' => $this->distinctColumn('module'),
            'actions' => $this->distinctColumn('action'),
            'filters' => $request->only(['from', 'to', 'branch_id', 'user_id', 'module', 'action']),
        ]);
    }

    public function downloadActivityLogs(Request $request): Response
    {
        $records = $this->filteredQuery($request)
            ->with(['user', 'branch'])
            ->orderByDesc('created_at')
            ->get();

        $data = $records->map(function (AuditLog $log): array {
            return [
                'timestamp' => $log->created_at?->format('Y-m-d H:i:s'),
                'user' => $log->user?->name ?? ($log->user_id ? "User #{$log->user_id}" : 'System'),
                'role' => $log->role,
                'branch' => $log->branch_name ?? $log->branch?->name,
                'module' => $log->module,
                'action' => $log->action,
                'record_id' => $log->auditable_id,
                'description' => $log->description,
                'ip_address' => $log->ip_address,
                'metadata' => $log->metadata,
            ];
        })->values();

        return response()->json($data);
    }

    public function security(): View
    {
        $setting = SecuritySetting::current() ?? new SecuritySetting([
            'turnstile_enabled' => false,
            'idrive_enabled' => false,
            'idrive_prefix' => SecuritySetting::DEFAULT_BACKUP_PREFIX,
            'idrive_use_path_style' => true,
            'idrive_retention_days' => SecuritySetting::DEFAULT_BACKUP_RETENTION_DAYS,
            'idrive_schedule_frequency' => SecuritySetting::DEFAULT_BACKUP_FREQUENCY,
            'idrive_schedule_time' => SecuritySetting::DEFAULT_BACKUP_TIME,
        ]);

        return view('settings.security', [
            'setting' => $setting,
            'hasSecret' => $setting->hasSecretKey(),
            'isConfigured' => $setting->isTurnstileConfigured(),
            'isActive' => $setting->isTurnstileActive(),
            'hasIdriveAccessKey' => $setting->hasIdriveAccessKey(),
            'hasIdriveSecretKey' => $setting->hasIdriveSecretKey(),
            'isIdriveConfigured' => $setting->isIdriveConfigured(),
            'isIdriveActive' => $setting->isIdriveActive(),
            'isProduction' => app()->isProduction(),
            'hostnamesText' => implode(', ', $setting->allowedHostnames()),
            'defaultHostname' => strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]);
    }

    public function updateSecurity(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'turnstile_enabled' => ['nullable', 'boolean'],
            'turnstile_site_key' => ['nullable', 'string', 'max:255'],
            'turnstile_secret_key' => ['nullable', 'string', 'max:255'],
            'clear_turnstile_secret' => ['nullable', 'boolean'],
            'turnstile_hostnames' => ['nullable', 'string', 'max:1000'],
        ]);

        $setting = SecuritySetting::current() ?? new SecuritySetting;
        $siteKey = trim((string) ($validated['turnstile_site_key'] ?? ''));
        $submittedSecret = trim((string) ($validated['turnstile_secret_key'] ?? ''));
        $clearSecret = $request->boolean('clear_turnstile_secret');
        $enabled = $request->boolean('turnstile_enabled');

        $hostnames = SecuritySetting::parseHostnames($validated['turnstile_hostnames'] ?? null);
        $invalidHostnames = array_filter($hostnames, function (string $hostname): bool {
            return ! preg_match('/^(?:\[[0-9a-f:]+\]|[a-z0-9.-]+)$/i', $hostname)
                || str_contains($hostname, '..')
                || str_starts_with($hostname, '-')
                || str_ends_with($hostname, '-');
        });

        if ($invalidHostnames !== []) {
            throw ValidationException::withMessages([
                'turnstile_hostnames' => 'Enter valid hostnames only (for example: gmr.nfa12.top). Invalid: '.implode(', ', $invalidHostnames),
            ]);
        }

        if (app()->isProduction()) {
            $localHostnames = array_values(array_intersect($hostnames, ['localhost', '127.0.0.1', '::1', '[::1]']));
            if ($localHostnames !== []) {
                throw ValidationException::withMessages([
                    'turnstile_hostnames' => 'Production allowed hostnames must not include localhost or 127.0.0.1.',
                ]);
            }
        }

        $nextSecret = $clearSecret
            ? null
            : ($submittedSecret !== '' ? $submittedSecret : $setting->turnstile_secret_key);

        if ($clearSecret && $submittedSecret === '') {
            $enabled = false;
        }

        $isConfigured = $siteKey !== '' && filled($nextSecret) && $hostnames !== [];

        if ($enabled && ! $isConfigured) {
            $missing = [];
            if ($siteKey === '') {
                $missing[] = 'Site Key';
            }
            if (! filled($nextSecret)) {
                $missing[] = 'Secret Key';
            }
            if ($hostnames === []) {
                $missing[] = 'Allowed Hostnames';
            }

            throw ValidationException::withMessages([
                'turnstile_enabled' => 'Provide '.implode(', ', $missing).' before enabling Cloudflare Turnstile.',
            ]);
        }

        $setting->fill([
            'turnstile_enabled' => $enabled && $isConfigured,
            'turnstile_site_key' => $siteKey !== '' ? $siteKey : null,
            'turnstile_secret_key' => $nextSecret,
            'turnstile_hostnames' => $hostnames !== [] ? implode(', ', $hostnames) : null,
            'updated_by' => $request->user()?->id,
        ]);
        $setting->save();

        AuditLog::create([
            'module' => 'settings',
            'action' => 'SECURITY_SETTINGS_UPDATED',
            'description' => $setting->isTurnstileActive()
                ? 'Cloudflare Turnstile settings updated and enabled'
                : 'Cloudflare Turnstile settings updated (inactive)',
            'ip_address' => $request->ip(),
            'user_id' => $request->user()?->id,
            'role' => $request->user()?->role,
            'metadata' => [
                'turnstile_enabled' => $setting->turnstile_enabled,
                'turnstile_configured' => $setting->isTurnstileConfigured(),
                'turnstile_hostnames' => $hostnames,
                'secret_updated' => $submittedSecret !== '',
                'secret_cleared' => $clearSecret,
            ],
        ]);

        $statusMessage = $setting->isTurnstileActive()
            ? 'Security settings saved. Cloudflare Turnstile is now active.'
            : 'Security settings saved. Cloudflare Turnstile is currently inactive, so users will not be blocked when signing in.';

        return back()->with('status', $statusMessage);
    }

    public function updateSecurityBackup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'idrive_enabled' => ['nullable', 'boolean'],
            'idrive_access_key_id' => ['nullable', 'string', 'max:255'],
            'idrive_secret_access_key' => ['nullable', 'string', 'max:255'],
            'clear_idrive_access_key' => ['nullable', 'boolean'],
            'clear_idrive_secret_key' => ['nullable', 'boolean'],
            'idrive_endpoint' => ['nullable', 'url', 'max:500'],
            'idrive_region' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/i'],
            'idrive_bucket' => ['nullable', 'string', 'max:191'],
            'idrive_prefix' => ['nullable', 'string', 'max:191'],
            'idrive_use_path_style' => ['nullable', 'boolean'],
            'idrive_retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'idrive_schedule_frequency' => ['required', Rule::in(SecuritySetting::BACKUP_FREQUENCIES)],
            'idrive_schedule_time' => ['nullable', 'date_format:H:i'],
        ]);

        $setting = SecuritySetting::current() ?? new SecuritySetting;
        $submittedAccessKey = trim((string) ($validated['idrive_access_key_id'] ?? ''));
        $submittedSecretKey = trim((string) ($validated['idrive_secret_access_key'] ?? ''));
        $clearAccessKey = $request->boolean('clear_idrive_access_key');
        $clearSecretKey = $request->boolean('clear_idrive_secret_key');
        $enabled = $request->boolean('idrive_enabled');

        $endpoint = trim((string) ($validated['idrive_endpoint'] ?? ''));
        if ($endpoint !== '' && app()->isProduction() && ! str_starts_with(strtolower($endpoint), 'https://')) {
            throw ValidationException::withMessages([
                'idrive_endpoint' => 'The IDrive e2 endpoint must use https:// in production.',
            ]);
        }

        $prefix = trim((string) ($validated['idrive_prefix'] ?? SecuritySetting::DEFAULT_BACKUP_PREFIX), "/\\ \t\n\r\0\x0B");
        if (str_contains($prefix, '..')) {
            throw ValidationException::withMessages([
                'idrive_prefix' => 'The backup folder prefix must not contain "..".',
            ]);
        }

        $region = trim((string) ($validated['idrive_region'] ?? ''));
        $bucket = trim((string) ($validated['idrive_bucket'] ?? ''));

        $nextAccessKey = $clearAccessKey
            ? null
            : ($submittedAccessKey !== '' ? $submittedAccessKey : $setting->idrive_access_key_id);
        $nextSecretKey = $clearSecretKey
            ? null
            : ($submittedSecretKey !== '' ? $submittedSecretKey : $setting->idrive_secret_access_key);

        if (($clearAccessKey && $submittedAccessKey === '') || ($clearSecretKey && $submittedSecretKey === '')) {
            $enabled = false;
        }

        $isConfigured = filled($nextAccessKey)
            && filled($nextSecretKey)
            && $endpoint !== ''
            && $region !== ''
            && $bucket !== '';

        if ($enabled && ! $isConfigured) {
            $missing = [];
            if (! filled($nextAccessKey)) {
                $missing[] = 'Access Key ID';
            }
            if (! filled($nextSecretKey)) {
                $missing[] = 'Secret Access Key';
            }
            if ($endpoint === '') {
                $missing[] = 'Endpoint URL';
            }
            if ($region === '') {
                $missing[] = 'Region';
            }
            if ($bucket === '') {
                $missing[] = 'Bucket Name';
            }

            throw ValidationException::withMessages([
                'idrive_enabled' => 'Provide '.implode(', ', $missing).' before enabling automated IDrive e2 backups.',
            ]);
        }

        $setting->fill([
            'idrive_enabled' => $enabled && $isConfigured,
            'idrive_access_key_id' => $nextAccessKey,
            'idrive_secret_access_key' => $nextSecretKey,
            'idrive_endpoint' => $endpoint !== '' ? rtrim($endpoint, '/') : null,
            'idrive_region' => $region !== '' ? strtolower($region) : null,
            'idrive_bucket' => $bucket !== '' ? $bucket : null,
            'idrive_prefix' => $prefix !== '' ? $prefix : SecuritySetting::DEFAULT_BACKUP_PREFIX,
            'idrive_use_path_style' => $request->boolean('idrive_use_path_style'),
            'idrive_retention_days' => (int) $validated['idrive_retention_days'],
            'idrive_schedule_frequency' => $validated['idrive_schedule_frequency'],
            'idrive_schedule_time' => $validated['idrive_schedule_time'] ?: SecuritySetting::DEFAULT_BACKUP_TIME,
            'updated_by' => $request->user()?->id,
        ]);
        $setting->save();

        AuditLog::create([
            'module' => 'settings',
            'action' => 'IDRIVE_SETTINGS_UPDATED',
            'description' => $setting->isIdriveActive()
                ? 'IDrive e2 backup settings updated and enabled'
                : 'IDrive e2 backup settings updated (inactive)',
            'ip_address' => $request->ip(),
            'user_id' => $request->user()?->id,
            'role' => $request->user()?->role,
            'metadata' => [
                'idrive_enabled' => $setting->idrive_enabled,
                'idrive_configured' => $setting->isIdriveConfigured(),
                'idrive_bucket' => $setting->idrive_bucket,
                'idrive_region' => $setting->idrive_region,
                'idrive_prefix' => $setting->normalizedBackupPrefix(),
                'idrive_retention_days' => $setting->idrive_retention_days,
                'idrive_schedule_frequency' => $setting->idrive_schedule_frequency,
                'idrive_schedule_time' => $setting->idrive_schedule_time,
                'access_key_updated' => $submittedAccessKey !== '',
                'secret_key_updated' => $submittedSecretKey !== '',
                'access_key_cleared' => $clearAccessKey,
                'secret_key_cleared' => $clearSecretKey,
            ],
        ]);

        $statusMessage = $setting->isIdriveActive()
            ? 'IDrive e2 backup settings saved. Automated database backups are now active.'
            : 'IDrive e2 backup settings saved. Automated backups are currently inactive.';

        return back()->with('status', $statusMessage);
    }

    public function testSecurityBackup(IdriveBackupService $backupService): RedirectResponse
    {
        $setting = SecuritySetting::current();
        if (! $setting || ! $setting->isIdriveConfigured()) {
            return back()->withErrors([
                'idrive_backup' => 'Save your IDrive e2 credentials, endpoint, region, and bucket before testing the connection.',
            ]);
        }

        $result = $backupService->testConnection($setting);

        if (! $result['ok']) {
            return back()->withErrors(['idrive_backup' => $result['message']]);
        }

        return back()->with('status', $result['message']);
    }

    public function runSecurityBackup(Request $request, IdriveBackupService $backupService): RedirectResponse
    {
        $setting = SecuritySetting::current();
        if (! $setting || ! $setting->isIdriveConfigured()) {
            return back()->withErrors([
                'idrive_backup' => 'Save your IDrive e2 credentials, endpoint, region, and bucket before running a backup.',
            ]);
        }

        $result = $backupService->backupDatabase(
            setting: $setting,
            actorId: $request->user()?->id,
            actorRole: $request->user()?->role,
            ipAddress: $request->ip(),
            force: true,
        );

        if (! $result['ok']) {
            return back()->withErrors(['idrive_backup' => $result['message']]);
        }

        return back()->with('status', $result['message']);
    }

    /**
     * Build the combinable filter query used by the page and the JSON download.
     *
     * @return Builder<AuditLog>
     */
    private function filteredQuery(Request $request): Builder
    {
        return AuditLog::query()
            ->betweenDates($request->input('from'), $request->input('to'))
            ->when($request->input('branch_id'), fn (Builder $q, $value) => $q->where('branch_id', $value))
            ->when($request->input('user_id'), fn (Builder $q, $value) => $q->where('user_id', $value))
            ->when($request->input('module'), fn (Builder $q, $value) => $q->where('module', $value))
            ->when($request->input('action'), fn (Builder $q, $value) => $q->where('action', $value));
    }

    /**
     * @return Collection<int, string>
     */
    private function distinctColumn(string $column): Collection
    {
        return AuditLog::query()
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column);
    }
}
