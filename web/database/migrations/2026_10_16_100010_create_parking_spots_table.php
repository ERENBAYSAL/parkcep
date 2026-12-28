<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parking_spots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('parking_lot_id')->constrained('parking_lots')->restrictOnDelete();
            $table->string('code', 16);
            $table->string('status', 20)->default('available')->index();
            $table->unsignedSmallInteger('grid_row')->nullable();
            $table->unsignedSmallInteger('grid_col')->nullable();
            $table->timestamps();

            $table->unique(['parking_lot_id', 'code']);
            $table->unique(['parking_lot_id', 'grid_row', 'grid_col']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_spots');
    }
};
