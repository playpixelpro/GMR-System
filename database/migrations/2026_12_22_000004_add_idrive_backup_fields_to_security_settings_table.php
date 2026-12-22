<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('security_settings', function (Blueprint $table): void {
            $table->boolean('idrive_enabled')->default(false)->after('turnstile_hostnames');
            $table->text('idrive_access_key_id')->nullable()->after('idrive_enabled');
            $table->text('idrive_secret_access_key')->nullable()->after('idrive_access_key_id');
            $table->text('idrive_endpoint')->nullable()->after('idrive_secret_access_key');
            $table->string('idrive_region', 100)->nullable()->after('idrive_endpoint');
            $table->string('idrive_bucket', 191)->nullable()->after('idrive_region');
            $table->string('idrive_prefix', 191)->nullable()->default('db-backups')->after('idrive_bucket');
            $table->boolean('idrive_use_path_style')->default(true)->after('idrive_prefix');
            $table->unsignedInteger('idrive_retention_days')->default(30)->after('idrive_use_path_style');
            $table->string('idrive_schedule_frequency', 20)->default('daily')->after('idrive_retention_days');
            $table->string('idrive_schedule_time', 5)->nullable()->default('02:00')->after('idrive_schedule_frequency');
            $table->timestamp('idrive_last_backup_at')->nullable()->after('idrive_schedule_time');
            $table->string('idrive_last_backup_status', 20)->nullable()->after('idrive_last_backup_at');
            $table->text('idrive_last_backup_message')->nullable()->after('idrive_last_backup_status');
            $table->string('idrive_last_backup_file', 255)->nullable()->after('idrive_last_backup_message');
        });
    }

    public function down(): void
    {
        Schema::table('security_settings', function (Blueprint $table): void {
            $table->dropColumn([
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
            ]);
        });
    }
};
