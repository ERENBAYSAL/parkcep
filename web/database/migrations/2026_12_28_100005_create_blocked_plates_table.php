<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_plates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('plate', 12);
            $table->string('reason', 200);
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            // Listeye alındıktan sonra kapıda en son sorgulandığı an ve yer.
            $table->dateTime('last_seen_at')->nullable();
            $table->foreignId('last_seen_lot_id')->nullable()->constrained('parking_lots')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'plate']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_plates');
    }
};
