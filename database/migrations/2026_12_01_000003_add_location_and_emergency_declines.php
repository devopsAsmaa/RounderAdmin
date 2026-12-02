<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'latitude')) {
                    $table->decimal('latitude', 10, 8)->nullable()->after('locale');
                }
                if (!Schema::hasColumn('users', 'longitude')) {
                    $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
                }
                if (!Schema::hasColumn('users', 'location_updated_at')) {
                    $table->timestamp('location_updated_at')->nullable()->after('longitude');
                }
            });
        }

        if (!Schema::hasTable('emergency_request_declines')) {
            Schema::create('emergency_request_declines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('emergency_request_id')
                    ->constrained('emergency_requests', 'id', 'erd_emergency_request_fk')
                    ->cascadeOnDelete();
                $table->foreignId('technician_id')
                    ->constrained('users', 'id', 'erd_technician_fk')
                    ->cascadeOnDelete();
                $table->text('reason')->nullable();
                $table->timestamp('declined_at')->nullable();
                $table->timestamps();

                $table->unique(['emergency_request_id', 'technician_id'], 'erd_request_tech_unique');
                $table->index(['technician_id', 'declined_at'], 'erd_tech_declined_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_request_declines');

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $drop = [];
                foreach (['latitude', 'longitude', 'location_updated_at'] as $column) {
                    if (Schema::hasColumn('users', $column)) {
                        $drop[] = $column;
                    }
                }
                if ($drop !== []) {
                    $table->dropColumn($drop);
                }
            });
        }
    }
};
