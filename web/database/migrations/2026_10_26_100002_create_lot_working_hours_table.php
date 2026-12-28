<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lot_working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->unsignedTinyInteger('weekday');                 // 1 = Pazartesi ... 7 = Pazar
            $table->string('status', 12);                           // open_24h | hours | closed
            $table->unsignedSmallInteger('opens_minute')->nullable();   // gece yarisindan itibaren dakika (0-1439)
            $table->unsignedSmallInteger('closes_minute')->nullable();  // 1-1440 (1440 = gece yarisi)
            $table->timestamps();

            $table->unique(['parking_lot_id', 'weekday']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lot_working_hours');
    }
};
