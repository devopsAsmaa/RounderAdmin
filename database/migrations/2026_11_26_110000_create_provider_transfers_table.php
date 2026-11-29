<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_profile_id')->constrained('provider_profiles')->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->decimal('amount', 12, 2)->unsigned();
            $table->string('reference_number', 100)->nullable();
            $table->string('receipt_photo_path', 255)->nullable();
            $table->date('transfer_date');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['provider_profile_id', 'transfer_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_transfers');
    }
};
