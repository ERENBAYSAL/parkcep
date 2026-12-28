<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('discount_type', 10); // percent | amount
            $table->unsignedInteger('discount_value'); // yüzde veya kuruş
            $table->string('audience', 20)->default('all'); // all | reservation | walk_in
            $table->unsignedInteger('min_minutes')->default(0);
            $table->json('weekdays')->nullable(); // 1 (pazartesi) - 7; boşsa her gün
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('paused_at')->nullable();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'ends_at']);
        });

        // Kayıt yoksa kampanya işletmenin bütün otoparklarında geçerlidir.
        Schema::create('campaign_parking_lot', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parking_lot_id')->constrained()->cascadeOnDelete();
            $table->primary(['campaign_id', 'parking_lot_id']);
        });

        Schema::table('parking_sessions', function (Blueprint $table) {
            // Girişte geçerli kampanyaların kopyası: sonradan yapılan değişiklik içerideki aracı etkilemez.
            $table->json('campaign_offers')->nullable()->after('tariff_terms');
            // Çıkışta uygulanan kampanya ve indirim.
            $table->foreignId('campaign_id')->nullable()->after('campaign_offers')->constrained()->restrictOnDelete();
            $table->unsignedInteger('discount_kurus')->default(0)->after('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
            $table->dropColumn(['campaign_offers', 'discount_kurus']);
        });

        Schema::dropIfExists('campaign_parking_lot');
        Schema::dropIfExists('campaigns');
    }
};
