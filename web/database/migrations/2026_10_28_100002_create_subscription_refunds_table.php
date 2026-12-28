<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Abonelik iptalinde iade karari. Kural iptal anindaki halinde kopyalanir; tutarlar sonradan degismez.
        // Yalnizca bekleyen kayit "tamamlandi" olarak isaretlenebilir; silinemez.
        Schema::create('subscription_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->foreignId('subscription_id')->unique()->constrained('subscriptions')->restrictOnDelete();
            $table->string('mode', 16);
            $table->unsignedTinyInteger('percent');
            $table->bigInteger('price_kurus');
            $table->bigInteger('refund_kurus');
            $table->bigInteger('retained_kurus');
            $table->string('sale_method', 8);
            $table->string('status', 16);                       // pending | completed | not_eligible
            $table->string('completed_method', 8)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['parking_lot_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_refunds');
    }
};
