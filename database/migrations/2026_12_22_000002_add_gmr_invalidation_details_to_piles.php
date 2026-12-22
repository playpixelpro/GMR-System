<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('piles', function (Blueprint $table): void {
            $table->timestamp('gmr_voided_at')->nullable()->after('gmr_locked_at');
            $table->foreignId('gmr_voided_by')->nullable()->after('gmr_voided_at')->constrained('users')->nullOnDelete();
            $table->text('gmr_void_reason')->nullable()->after('gmr_voided_by');
        });
    }

    public function down(): void
    {
        Schema::table('piles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('gmr_voided_by');
            $table->dropColumn(['gmr_voided_at', 'gmr_void_reason']);
        });
    }
};
