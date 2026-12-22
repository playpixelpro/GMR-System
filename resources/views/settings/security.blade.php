@extends('layouts.app')

@section('title', 'Security Settings')

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold">Security</h1>
            <p class="mt-1 text-sm text-base-content/70">
                Configure Cloudflare Turnstile bot verification for public authentication forms. When credentials are missing or Turnstile is turned off, users can still sign in without being blocked.
            </p>
        </div>
        @if ($isActive)
            <span class="badge badge-soft badge-success shrink-0 gap-1.5 px-3 py-3 text-xs font-semibold">
                <span class="icon-[tabler--shield-check] size-4" aria-hidden="true"></span>
                Active
            </span>
        @elseif ($isConfigured)
            <span class="badge badge-soft badge-neutral shrink-0 gap-1.5 px-3 py-3 text-xs font-semibold">
                <span class="icon-[tabler--shield-off] size-4" aria-hidden="true"></span>
                Disabled
            </span>
        @else
            <span class="badge badge-soft badge-warning shrink-0 gap-1.5 px-3 py-3 text-xs font-semibold">
                <span class="icon-[tabler--shield-question] size-4" aria-hidden="true"></span>
                Not Configured
            </span>
        @endif
    </div>

    @if (session('status'))
        <x-alert-box type="success" :message="session('status')" dismissible />
    @endif

    @if ($errors->any())
        <x-alert-box type="error" dismissible>
            @if ($errors->count() === 1)
                {{ $errors->first() }}
            @else
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </x-alert-box>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('settings.security.update') }}" class="flex h-full flex-col">
            @csrf
            @method('PUT')

            <section class="flex h-full flex-col rounded-xl border border-base-content/10 bg-base-100 shadow-sm">
                <div class="flex items-start gap-3 border-b border-base-content/10 px-5 py-4">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <span class="icon-[tabler--cloud-lock] size-5" aria-hidden="true"></span>
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold">Cloudflare Turnstile</h2>
                        <p class="mt-0.5 text-sm text-base-content/70">
                            Enter the Site Key, Secret Key, and allowed frontend hostnames from your Cloudflare Turnstile widget. The secret key is stored encrypted and never displayed again after saving.
                        </p>
                    </div>
                </div>

            <div class="space-y-5 p-5">
                <label class="flex cursor-pointer items-start justify-between gap-4 rounded-lg border border-base-content/10 bg-base-200/40 p-4">
                    <div class="min-w-0">
                        <span class="block text-sm font-semibold">Enable Cloudflare Turnstile verification</span>
                        <span class="mt-0.5 block text-xs text-base-content/70">
                            Verification only runs when this toggle is on <strong>and</strong> Site Key, Secret Key, and Allowed Hostnames are all configured.
                        </span>
                    </div>
                    <input type="hidden" name="turnstile_enabled" value="0">
                    <input
                        type="checkbox"
                        name="turnstile_enabled"
                        value="1"
                        class="switch switch-primary mt-0.5 shrink-0"
                        @checked(old('turnstile_enabled', $setting->turnstile_enabled))
                    >
                </label>

                <div class="grid grid-cols-1 gap-5">
                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Turnstile Site Key</span>
                        <input
                            type="text"
                            name="turnstile_site_key"
                            value="{{ old('turnstile_site_key', $setting->turnstile_site_key) }}"
                            placeholder="0x4AAAAAAA..."
                            autocomplete="off"
                            class="input w-full font-mono text-sm"
                        >
                        <span class="mt-1 block text-xs text-base-content/60">Public key embedded in the login, registration, and password reset forms.</span>
                    </label>

                    <div class="space-y-2">
                        <label class="block">
                            <span class="label-text mb-1 flex flex-wrap items-center gap-2 p-0 text-sm font-medium">
                                <span>Turnstile Secret Key</span>
                                @if ($hasSecret)
                                    <span class="badge badge-soft badge-success text-[11px]">Saved (encrypted)</span>
                                @else
                                    <span class="badge badge-soft badge-neutral text-[11px]">Not set</span>
                                @endif
                            </span>
                            <input
                                type="password"
                                name="turnstile_secret_key"
                                value=""
                                placeholder="{{ $hasSecret ? 'Leave blank to keep the currently saved secret key' : '0x4AAAAAAA...' }}"
                                autocomplete="new-password"
                                class="input w-full font-mono text-sm"
                            >
                            <span class="mt-1 block text-xs text-base-content/60">
                                Used only by the server when calling Cloudflare Siteverify. Leave blank to keep the existing saved key.
                            </span>
                        </label>

                        @if ($hasSecret)
                            <label class="flex w-fit cursor-pointer items-center gap-2 text-xs text-error">
                                <input type="checkbox" name="clear_turnstile_secret" value="1" class="checkbox checkbox-error checkbox-xs" @checked(old('clear_turnstile_secret'))>
                                <span>Remove the saved secret key (Turnstile will be deactivated)</span>
                            </label>
                        @endif
                    </div>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Allowed Hostnames</span>
                        <textarea
                            name="turnstile_hostnames"
                            rows="2"
                            placeholder="{{ $defaultHostname !== '' && ! ($isProduction && in_array($defaultHostname, ['localhost', '127.0.0.1'], true)) ? $defaultHostname : 'gmr.nfa12.top' }}"
                            class="textarea w-full font-mono text-sm"
                        >{{ old('turnstile_hostnames', $hostnamesText) }}</textarea>
                        <span class="mt-1 block text-xs text-base-content/60">
                            Comma-separated hostnames verified against Cloudflare's Siteverify response (no <code>https://</code> or path).
                            @if ($isProduction)
                                Production must <strong>not</strong> include <code>localhost</code> or <code>127.0.0.1</code>.
                            @else
                                For local testing you can use <code>localhost, 127.0.0.1</code>.
                            @endif
                        </span>
                    </label>
                </div>

                <div class="rounded-lg border border-base-content/10 bg-base-200/30 p-4">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-base-content/70">Protected Forms</h3>
                    <div class="mt-2.5 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2 2xl:grid-cols-3">
                        <div class="flex items-center gap-2 rounded-md border border-base-content/10 bg-base-100 px-3 py-2">
                            <span class="icon-[tabler--login] size-4 shrink-0 text-primary" aria-hidden="true"></span>
                            <div>
                                <div class="font-medium">Login</div>
                                <div class="font-mono text-[11px] text-base-content/60">action: login</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 rounded-md border border-base-content/10 bg-base-100 px-3 py-2">
                            <span class="icon-[tabler--user-plus] size-4 shrink-0 text-primary" aria-hidden="true"></span>
                            <div>
                                <div class="font-medium">Registration</div>
                                <div class="font-mono text-[11px] text-base-content/60">action: register</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 rounded-md border border-base-content/10 bg-base-100 px-3 py-2">
                            <span class="icon-[tabler--mail-forward] size-4 shrink-0 text-primary" aria-hidden="true"></span>
                            <div>
                                <div class="font-medium">Forgot Password</div>
                                <div class="font-mono text-[11px] text-base-content/60">action: forgot_password</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-auto flex flex-col-reverse gap-3 border-t border-base-content/10 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-base-content/60">
                    @if ($setting->updated_at)
                        Last updated {{ $setting->updated_at->format('M d, Y h:i A') }}
                        @if ($setting->updatedBy)
                            by {{ $setting->updatedBy->name }}
                        @endif
                    @else
                        No Turnstile credentials saved yet. Users can log in normally.
                    @endif
                </p>
                <button type="submit" class="btn btn-primary gap-2">
                    <span class="icon-[tabler--device-floppy] size-4" aria-hidden="true"></span>
                    Save Security Settings
                </button>
            </div>
            </section>
        </form>

        <section class="flex h-full flex-col rounded-xl border border-base-content/10 bg-base-100 shadow-sm">
        <div class="flex flex-col gap-3 border-b border-base-content/10 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <span class="icon-[tabler--database-export] size-5" aria-hidden="true"></span>
                </span>
                <div class="min-w-0">
                    <h2 class="text-base font-semibold">IDrive e2 Automated Database Backup</h2>
                    <p class="mt-0.5 text-sm text-base-content/70">
                        Automatically creates a compressed database-only backup (<code>.sql.gz</code>) and uploads it to your IDrive e2 bucket. Keys are stored encrypted and never displayed again after saving.
                    </p>
                </div>
            </div>
            @if ($isIdriveActive)
                <span class="badge badge-soft badge-success shrink-0 gap-1.5 px-3 py-3 text-xs font-semibold">
                    <span class="icon-[tabler--cloud-check] size-4" aria-hidden="true"></span>
                    Active
                </span>
            @elseif ($isIdriveConfigured)
                <span class="badge badge-soft badge-neutral shrink-0 gap-1.5 px-3 py-3 text-xs font-semibold">
                    <span class="icon-[tabler--cloud-off] size-4" aria-hidden="true"></span>
                    Disabled
                </span>
            @else
                <span class="badge badge-soft badge-warning shrink-0 gap-1.5 px-3 py-3 text-xs font-semibold">
                    <span class="icon-[tabler--cloud-question] size-4" aria-hidden="true"></span>
                    Not Configured
                </span>
            @endif
        </div>

        <form method="POST" action="{{ route('settings.security.backup.update') }}" class="flex flex-1 flex-col">
            @csrf
            @method('PUT')

            <div class="space-y-5 p-5">
                @if ($setting->idrive_last_backup_at)
                    <div class="flex flex-col gap-1 rounded-lg border {{ $setting->idrive_last_backup_status === 'success' ? 'border-success/20 bg-success/5' : 'border-error/20 bg-error/5' }} p-3.5 text-xs sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 space-y-0.5">
                            <div class="font-semibold {{ $setting->idrive_last_backup_status === 'success' ? 'text-success' : 'text-error' }}">
                                Last backup: {{ $setting->idrive_last_backup_status === 'success' ? 'Succeeded' : 'Failed' }}
                                &bull; {{ $setting->idrive_last_backup_at->format('M d, Y h:i A') }}
                            </div>
                            @if ($setting->idrive_last_backup_message)
                                <p class="text-base-content/70">{{ $setting->idrive_last_backup_message }}</p>
                            @endif
                            @if ($setting->idrive_last_backup_file)
                                <p class="truncate font-mono text-[11px] text-base-content/60">{{ $setting->idrive_last_backup_file }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                <label class="flex cursor-pointer items-start justify-between gap-4 rounded-lg border border-base-content/10 bg-base-200/40 p-4">
                    <div class="min-w-0">
                        <span class="block text-sm font-semibold">Enable automated database backups</span>
                        <span class="mt-0.5 block text-xs text-base-content/70">
                            Requires Access Key ID, Secret Access Key, Endpoint URL, Region, and Bucket Name. Backups include database data only.
                        </span>
                    </div>
                    <input type="hidden" name="idrive_enabled" value="0">
                    <input
                        type="checkbox"
                        name="idrive_enabled"
                        value="1"
                        class="switch switch-primary mt-0.5 shrink-0"
                        @checked(old('idrive_enabled', $setting->idrive_enabled))
                    >
                </label>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div class="space-y-2">
                        <label class="block">
                            <span class="label-text mb-1 flex flex-wrap items-center gap-2 p-0 text-sm font-medium">
                                <span>Access Key ID</span>
                                @if ($hasIdriveAccessKey)
                                    <span class="badge badge-soft badge-success text-[11px]">Saved (encrypted)</span>
                                @else
                                    <span class="badge badge-soft badge-neutral text-[11px]">Not set</span>
                                @endif
                            </span>
                            <input
                                type="password"
                                name="idrive_access_key_id"
                                value=""
                                placeholder="{{ $hasIdriveAccessKey ? 'Leave blank to keep saved key' : 'IDrive e2 Access Key ID' }}"
                                autocomplete="new-password"
                                class="input w-full font-mono text-sm"
                            >
                        </label>
                        @if ($hasIdriveAccessKey)
                            <label class="flex w-fit cursor-pointer items-center gap-2 text-xs text-error">
                                <input type="checkbox" name="clear_idrive_access_key" value="1" class="checkbox checkbox-error checkbox-xs" @checked(old('clear_idrive_access_key'))>
                                <span>Remove saved access key</span>
                            </label>
                        @endif
                    </div>

                    <div class="space-y-2">
                        <label class="block">
                            <span class="label-text mb-1 flex flex-wrap items-center gap-2 p-0 text-sm font-medium">
                                <span>Secret Access Key</span>
                                @if ($hasIdriveSecretKey)
                                    <span class="badge badge-soft badge-success text-[11px]">Saved (encrypted)</span>
                                @else
                                    <span class="badge badge-soft badge-neutral text-[11px]">Not set</span>
                                @endif
                            </span>
                            <input
                                type="password"
                                name="idrive_secret_access_key"
                                value=""
                                placeholder="{{ $hasIdriveSecretKey ? 'Leave blank to keep saved secret' : 'IDrive e2 Secret Access Key' }}"
                                autocomplete="new-password"
                                class="input w-full font-mono text-sm"
                            >
                        </label>
                        @if ($hasIdriveSecretKey)
                            <label class="flex w-fit cursor-pointer items-center gap-2 text-xs text-error">
                                <input type="checkbox" name="clear_idrive_secret_key" value="1" class="checkbox checkbox-error checkbox-xs" @checked(old('clear_idrive_secret_key'))>
                                <span>Remove saved secret key</span>
                            </label>
                        @endif
                    </div>

                    <label class="block md:col-span-2">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Endpoint URL</span>
                        <input
                            type="url"
                            name="idrive_endpoint"
                            value="{{ old('idrive_endpoint', $setting->idrive_endpoint) }}"
                            placeholder="https://xxxx.idrivee2-xx.com"
                            autocomplete="off"
                            class="input w-full font-mono text-sm"
                        >
                        <span class="mt-1 block text-xs text-base-content/60">
                            Copy the unique S3-compatible endpoint from your IDrive e2 dashboard.
                            @if ($isProduction)
                                Must start with <code>https://</code>.
                            @endif
                        </span>
                    </label>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Region</span>
                        <input
                            type="text"
                            name="idrive_region"
                            value="{{ old('idrive_region', $setting->idrive_region) }}"
                            placeholder="us-east-1"
                            autocomplete="off"
                            class="input w-full font-mono text-sm"
                        >
                    </label>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Bucket Name</span>
                        <input
                            type="text"
                            name="idrive_bucket"
                            value="{{ old('idrive_bucket', $setting->idrive_bucket) }}"
                            placeholder="gmr-db-backups"
                            autocomplete="off"
                            class="input w-full font-mono text-sm"
                        >
                    </label>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Folder Prefix</span>
                        <input
                            type="text"
                            name="idrive_prefix"
                            value="{{ old('idrive_prefix', $setting->idrive_prefix ?? \App\Models\SecuritySetting::DEFAULT_BACKUP_PREFIX) }}"
                            placeholder="db-backups"
                            autocomplete="off"
                            class="input w-full font-mono text-sm"
                        >
                        <span class="mt-1 block text-xs text-base-content/60">Only <code>.sql.gz</code> files inside this prefix are auto-pruned.</span>
                    </label>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Retention (days)</span>
                        <input
                            type="number"
                            name="idrive_retention_days"
                            min="1"
                            max="3650"
                            value="{{ old('idrive_retention_days', $setting->idrive_retention_days ?? \App\Models\SecuritySetting::DEFAULT_BACKUP_RETENTION_DAYS) }}"
                            class="input w-full text-sm"
                            required
                        >
                    </label>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Schedule Frequency</span>
                        <select name="idrive_schedule_frequency" class="select w-full text-sm" required>
                            @foreach (['hourly' => 'Hourly', 'daily' => 'Daily', 'weekly' => 'Weekly (Sunday)'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('idrive_schedule_frequency', $setting->idrive_schedule_frequency ?? \App\Models\SecuritySetting::DEFAULT_BACKUP_FREQUENCY) === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="block">
                        <span class="label-text mb-1 block p-0 text-sm font-medium">Backup Time (Asia/Manila)</span>
                        <input
                            type="time"
                            name="idrive_schedule_time"
                            value="{{ old('idrive_schedule_time', $setting->idrive_schedule_time ?? \App\Models\SecuritySetting::DEFAULT_BACKUP_TIME) }}"
                            class="input w-full text-sm"
                        >
                        <span class="mt-1 block text-xs text-base-content/60">Used for Daily and Weekly schedules.</span>
                    </label>
                </div>

                <label class="flex w-fit cursor-pointer items-center gap-2.5 text-sm">
                    <input type="hidden" name="idrive_use_path_style" value="0">
                    <input
                        type="checkbox"
                        name="idrive_use_path_style"
                        value="1"
                        class="checkbox checkbox-primary checkbox-sm"
                        @checked(old('idrive_use_path_style', $setting->idrive_use_path_style ?? true))
                    >
                    <span>Use path-style endpoint <span class="text-xs text-base-content/60">(recommended for IDrive e2)</span></span>
                </label>

                <div class="rounded-lg border border-base-content/10 bg-base-200/30 p-3.5 text-xs text-base-content/70">
                    <p class="font-semibold text-base-content">Server Scheduler Prerequisite</p>
                    <p class="mt-1">
                        Ensure your server runs <code>php artisan schedule:run</code> every minute via cron and has <code>mysqldump</code> installed so automatic backups execute on schedule.
                    </p>
                </div>
            </div>

            <div class="mt-auto flex flex-wrap items-center justify-end gap-2.5 border-t border-base-content/10 px-5 py-4">
                <button type="submit" class="btn btn-primary gap-2">
                    <span class="icon-[tabler--device-floppy] size-4" aria-hidden="true"></span>
                    Save Backup Settings
                </button>
            </div>
        </form>

        @if ($isIdriveConfigured)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-base-content/10 bg-base-200/30 px-5 py-3.5">
                <span class="text-xs text-base-content/70">Run an immediate check or upload a database-only backup using your saved credentials.</span>
                <div class="flex flex-wrap items-center gap-2">
                    <form method="POST" action="{{ route('settings.security.backup.test') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm gap-1.5">
                            <span class="icon-[tabler--plug-connected] size-4" aria-hidden="true"></span>
                            Test Connection
                        </button>
                    </form>
                    <form method="POST" action="{{ route('settings.security.backup.run') }}">
                        @csrf
                        <button type="submit" class="btn btn-soft btn-primary btn-sm gap-1.5">
                            <span class="icon-[tabler--cloud-upload] size-4" aria-hidden="true"></span>
                            Run Backup Now
                        </button>
                    </form>
                </div>
            </div>
        @endif
        </section>
    </div>
</div>
@endsection
