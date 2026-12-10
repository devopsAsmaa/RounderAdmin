<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sub_service_prices', function (Blueprint $table) {
            $table->unsignedBigInteger('provider_profile_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sub_service_prices', function (Blueprint $table) {
            $table->unsignedBigInteger('provider_profile_id')->nullable(false)->change();
        });
    }
};