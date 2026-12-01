<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('emergency_assignment_rules')) {
            Schema::create('emergency_assignment_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_profile_id')->constrained('provider_profiles')->cascadeOnDelete();
                $table->foreignId('emergency_type_id')->nullable()->constrained('emergency_types')->nullOnDelete();
                $table->foreignId('technician_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('region_id')->constrained('regions')->cascadeOnDelete();
                $table->integer('priority')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'region_id', 'emergency_type_id'], 'ear_active_region_type_idx');
                $table->index(['provider_profile_id', 'technician_id'], 'ear_provider_tech_idx');
            });
        }

        if (!Schema::hasTable('emergency_assignment_rule_cities')) {
            Schema::create('emergency_assignment_rule_cities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('emergency_assignment_rule_id')
                    ->constrained('emergency_assignment_rules', 'id', 'earc_rule_fk')
                    ->cascadeOnDelete();
                $table->foreignId('city_id')
                    ->constrained('cities', 'id', 'earc_city_fk')
                    ->cascadeOnDelete();

                $table->unique(['emergency_assignment_rule_id', 'city_id'], 'earc_rule_city_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_assignment_rule_cities');
        Schema::dropIfExists('emergency_assignment_rules');
    }
};
