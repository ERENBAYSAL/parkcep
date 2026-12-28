<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tariffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->string('pricing_model', 16);
            $table->unsignedBigInteger('hourly_rate_kurus')->nullable();
            $table->unsignedBigInteger('daily_rate_kurus')->nullable();
            $table->unsignedSmallInteger('free_minutes')->default(0);
            $table->unsignedBigInteger('daily_cap_kurus')->nullable();
            $table->unsignedBigInteger('subscription_daily_kurus')->nullable();
            $table->unsignedBigInteger('subscription_weekly_kurus')->nullable();
            $table->unsignedBigInteger('subscription_monthly_kurus')->nullable();
            $table->dateTime('effective_from');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['parking_lot_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tariffs');
    }
};
