<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_method', 50)->nullable()->after('reference');
            $table->unsignedBigInteger('payment_method_id')->nullable()->after('payment_method');
            $table->boolean('is_installment')->default(false)->after('payment_method_id');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'payment_method_id', 'is_installment']);
        });
    }
};
