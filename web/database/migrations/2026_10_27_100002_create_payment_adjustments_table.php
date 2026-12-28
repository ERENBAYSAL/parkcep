<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Para defteri: duzeltmelerin nakit/kart etkisi. Tutar isaretlidir (+ ek tahsilat, - iade). Yalnizca eklenir.
        Schema::create('payment_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->restrictOnDelete();
            $table->foreignId('session_correction_id')->constrained('session_corrections')->restrictOnDelete();
            $table->string('method', 8);                      // cash | card
            $table->bigInteger('amount_kurus');               // isaretli, sifir olamaz
            $table->string('reason', 255);
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'created_at']);
            $table->index(['parking_lot_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_adjustments');
    }
};
