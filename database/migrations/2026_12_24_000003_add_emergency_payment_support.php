<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emergency_requests', function (Blueprint $table) {
            $table->decimal('total_amount', 12, 2)->unsigned()->default(0)->after('description');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_id')->nullable()->change();
            $table->foreignId('emergency_request_id')
                ->nullable()
                ->after('booking_additional_work_id')
                ->constrained('emergency_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('emergency_request_id');
            $table->unsignedBigInteger('booking_id')->nullable(false)->change();
        });

        Schema::table('emergency_requests', function (Blueprint $table) {
            $table->dropColumn('total_amount');
        });
    }
};
