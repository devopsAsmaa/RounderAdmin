<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('sliders')) {
            Schema::create('sliders', function (Blueprint $table) {
                $table->id();
                $table->string('image_path', 255);
                $table->integer('sort_order')->default(0)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('slider_translations')) {
            Schema::create('slider_translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('slider_id')->constrained('sliders')->cascadeOnDelete();
                $table->string('locale', 10);
                $table->string('title', 180);
                $table->text('subtitle')->nullable();
                $table->timestamps();

                $table->unique(['slider_id', 'locale']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('slider_translations');
        Schema::dropIfExists('sliders');
    }
};
