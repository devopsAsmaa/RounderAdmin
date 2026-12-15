<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sub_services', 'estimated_time_minutes')) {
            Schema::table('sub_services', function (Blueprint $table) {
                $table->unsignedInteger('estimated_time_minutes')
                    ->default(30)
                    ->after('sort_order');
                  
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sub_services', 'estimated_time_minutes')) {
            Schema::table('sub_services', function (Blueprint $table) {
                $table->dropColumn('estimated_time_minutes');
            });
        }
    }
};
