<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tamamlanmis park islemlerinin duzeltme kayitlari. Asil islem ve odeme satirlari ASLA degistirilmez;
        // bu tablo yalnizca eklenir (degistirilemez, silinemez).
        Schema::create('session_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->restrictOnDelete();
            $table->string('type', 16);                       // times | fee | payment_method
            $table->string('reason', 255);
            $table->json('before');
            $table->json('after');
            $table->bigInteger('fee_before_kurus')->nullable();
            $table->bigInteger('fee_after_kurus')->nullable();
            $table->bigInteger('delta_kurus')->default(0);    // isaretli: duzeltilmis ucret - onceki ucret
            $table->string('settlement_method', 8)->nullable();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['parking_session_id', 'id']);
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_corrections');
    }
};
