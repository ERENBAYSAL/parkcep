<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->restrictOnDelete();
            $table->unsignedBigInteger('amount_kurus');
            $table->string('method', 8);
            $table->string('status', 12)->index();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            // Yalnizca beklemede/odendi kayitlarda dolu ve benzersiz: ayni islem icin mukerrer aktif odeme olamaz.
            $table->unsignedBigInteger('active_session_id')->nullable()->unique();
            $table->timestamps();

            $table->index(['parking_session_id', 'status']);
            $table->index(['business_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
