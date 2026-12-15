<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emergency_types') && !Schema::hasColumn('emergency_types', 'estimated_time_minutes')) {
            Schema::table('emergency_types', function (Blueprint $table) {
                $table->unsignedInteger('estimated_time_minutes')
                    ->default(30)
                    ->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('emergency_types') && Schema::hasColumn('emergency_types', 'estimated_time_minutes')) {
            Schema::table('emergency_types', function (Blueprint $table) {
                $table->dropColumn('estimated_time_minutes');
            });
        }
    }
};
