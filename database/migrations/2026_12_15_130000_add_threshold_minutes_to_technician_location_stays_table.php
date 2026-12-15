<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('technician_location_stays') && !Schema::hasColumn('technician_location_stays', 'threshold_minutes')) {
            Schema::table('technician_location_stays', function (Blueprint $table) {
                $table->unsignedInteger('threshold_minutes')
                    ->default(30)
                    ->after('reference_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('technician_location_stays') && Schema::hasColumn('technician_location_stays', 'threshold_minutes')) {
            Schema::table('technician_location_stays', function (Blueprint $table) {
                $table->dropColumn('threshold_minutes');
            });
        }
    }
};
