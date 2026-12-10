<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('technician_location_stays')) {
            Schema::create('technician_location_stays', function (Blueprint $table) {
                $table->id();
                $table->foreignId('technician_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('provider_profile_id')->nullable()->constrained('provider_profiles')->nullOnDelete();
                $table->foreignId('home_id')->nullable()->constrained('homes')->nullOnDelete();
                $table->string('reference_type', 32);
                $table->unsignedBigInteger('reference_id');
                $table->decimal('home_latitude', 10, 8)->nullable();
                $table->decimal('home_longitude', 11, 8)->nullable();
                $table->unsignedInteger('last_distance_meters')->nullable();
                $table->timestamp('entered_at');
                $table->timestamp('order_closed_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('left_at')->nullable();
                $table->timestamp('alerted_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->foreignId('resolved_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
                $table->string('status', 32)->default('monitoring');
                $table->timestamps();

                $table->index(['technician_id', 'status'], 'tls_tech_status_idx');
                $table->index(['status', 'entered_at'], 'tls_status_entered_idx');
                $table->index(['reference_type', 'reference_id'], 'tls_ref_idx');
            });
        }

        if (!Schema::hasTable('provider_notifications')) {
            Schema::create('provider_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_profile_id')->constrained('provider_profiles')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('type', 64);
                $table->string('title', 200);
                $table->text('body');
                $table->json('data')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'read_at', 'created_at'], 'pn_user_read_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_notifications');
        Schema::dropIfExists('technician_location_stays');
    }
};
