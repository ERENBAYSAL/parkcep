<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 64)->index();
            $table->string('title', 150);
            $table->text('body');
            $table->json('data')->nullable();
            $table->string('dedupe_key', 150);
            $table->dateTime('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // Ayni olay ayni kullaniciya yalnizca bir kez bildirilir.
            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
