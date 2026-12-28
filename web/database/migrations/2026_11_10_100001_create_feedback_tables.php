<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gelen geri bildirimler (sorun / oneri / sikayet / soru). Kayitlar silinmez; mesajlar degistirilemez.
        Schema::create('feedback_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->restrictOnDelete();
            $table->string('type', 12);                              // problem | suggestion | complaint | question
            $table->string('subject', 150);
            $table->string('status', 12)->default('new');            // new | in_progress | resolved | closed
            $table->string('priority', 8)->default('normal');        // low | normal | high (platform belirler)
            $table->string('context', 255)->nullable();              // gonderildigi sayfa
            $table->boolean('submitter_unread')->default(false);     // platform yanitladi, gonderen henuz okumadi
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('last_activity_at');
            $table->timestamps();

            $table->index(['status', 'last_activity_at']);
            $table->index(['user_id', 'last_activity_at']);
        });

        Schema::create('feedback_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('feedback_tickets')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);          // yalnizca platform ekibinin gordugu not
            $table->timestamp('created_at')->nullable();

            $table->index(['ticket_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_messages');
        Schema::dropIfExists('feedback_tickets');
    }
};
