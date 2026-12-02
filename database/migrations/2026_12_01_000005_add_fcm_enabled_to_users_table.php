<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'fcm_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('fcm_enabled')->default(true)->after('locale');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'fcm_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('fcm_enabled');
            });
        }
    }
};
