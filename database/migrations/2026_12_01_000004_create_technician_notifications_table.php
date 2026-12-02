<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('technician_notifications')) {
            Schema::create('technician_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('notification_type_id')->nullable()->constrained('notification_types')->nullOnDelete();
                $table->string('type', 80)->nullable();
                $table->string('reference_type', 80)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('title', 180);
                $table->text('body');
                $table->json('data')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'read_at', 'created_at'], 'tech_notif_user_read_created_idx');
                $table->index(['reference_type', 'reference_id'], 'tech_notif_ref_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_notifications');
    }
};
