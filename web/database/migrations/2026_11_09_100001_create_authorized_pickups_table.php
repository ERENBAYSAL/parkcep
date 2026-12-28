<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Musterinin "aracimi benim yerime su kisi teslim alabilir" kayitlari. Silinmez; iptal edilince revoked_at dolar.
        Schema::create('authorized_pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->restrictOnDelete();   // bos = musterinin tum araclari
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->string('relation', 60)->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authorized_pickups');
    }
};
