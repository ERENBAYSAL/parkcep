<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parking_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->foreignId('parking_spot_id')->constrained('parking_spots')->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->restrictOnDelete();
            $table->string('plate', 10);
            $table->foreignId('tariff_id')->constrained('tariffs')->restrictOnDelete();
            $table->json('tariff_terms');
            $table->string('status', 16);
            $table->dateTime('entry_at');
            $table->foreignId('entry_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('exit_at')->nullable();
            $table->foreignId('exit_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('duration_seconds')->nullable();
            $table->unsignedBigInteger('fee_kurus')->nullable();
            $table->dateTime('billed_until')->nullable();
            $table->json('fee_breakdown')->nullable();
            $table->dateTime('checkout_at')->nullable();
            $table->unsignedBigInteger('checkout_fee_kurus')->nullable();
            $table->json('checkout_breakdown')->nullable();
            // Yalnizca aktif islemde dolu; benzersiz olmalari ayni yer/plakanin iki kez "iceride" olmasini
            // veritabani seviyesinde engeller.
            $table->unsignedBigInteger('active_spot_id')->nullable()->unique();
            $table->string('active_plate', 10)->nullable();
            $table->timestamps();

            $table->unique('reservation_id');
            $table->unique(['business_id', 'active_plate']);
            $table->index(['parking_lot_id', 'status']);
            $table->index(['parking_lot_id', 'plate']);
            $table->index(['business_id', 'entry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_sessions');
    }
};
