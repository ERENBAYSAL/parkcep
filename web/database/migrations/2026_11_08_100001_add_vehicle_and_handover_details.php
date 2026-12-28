<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            // Arac ve birakan kisi (girisi yapan personel yazar)
            $table->string('vehicle_brand', 60)->nullable();
            $table->string('vehicle_model', 60)->nullable();
            $table->string('vehicle_color', 40)->nullable();
            $table->string('drop_off_name', 120)->nullable();
            $table->string('drop_off_phone', 20)->nullable();

            // Teslim guvenligi: kodun yalnizca ozeti tutulur; cikista silinir
            $table->string('pickup_code_hash', 64)->nullable();
            $table->unsignedTinyInteger('pickup_attempts')->default(0);

            // Teslim kaydi (cikista yazilir): code | exception | unverified
            $table->string('handover_type', 16)->nullable();
            $table->string('pickup_name', 120)->nullable();
            $table->string('pickup_phone', 20)->nullable();
            $table->string('pickup_relation', 60)->nullable();
            $table->string('handover_reason', 255)->nullable();
            $table->boolean('handover_id_checked')->nullable();
        });

        Schema::table('parking_lots', function (Blueprint $table) {
            // off | record | strict
            $table->string('handover_mode', 10)->default('off');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('color', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('color'));
        Schema::table('parking_lots', fn (Blueprint $table) => $table->dropColumn('handover_mode'));
        Schema::table('parking_sessions', fn (Blueprint $table) => $table->dropColumn([
            'vehicle_brand', 'vehicle_model', 'vehicle_color', 'drop_off_name', 'drop_off_phone',
            'pickup_code_hash', 'pickup_attempts', 'handover_type', 'pickup_name', 'pickup_phone',
            'pickup_relation', 'handover_reason', 'handover_id_checked',
        ]));
    }
};
