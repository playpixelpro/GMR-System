<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('millers', 'address')) {
            Schema::table('millers', function (Blueprint $table): void {
                $table->string('address', 191)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('millers', 'address')) {
            Schema::table('millers', function (Blueprint $table): void {
                $table->dropColumn('address');
            });
        }
    }
};
