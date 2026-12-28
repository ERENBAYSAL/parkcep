<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kullanıcının kategori bazlı bildirim tercihleri (kayıt yoksa varsayılanlar geçerlidir).
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 30);
            $table->boolean('email')->default(true);
            $table->boolean('in_app')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'category']);
        });

        // Daha önce görülen giriş cihazları: yeni cihazdan girişte güvenlik e-postası göndermek için.
        Schema::create('login_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('fingerprint', 64);
            $table->string('label', 120);
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');

            $table->unique(['user_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_devices');
        Schema::dropIfExists('notification_preferences');
    }
};
