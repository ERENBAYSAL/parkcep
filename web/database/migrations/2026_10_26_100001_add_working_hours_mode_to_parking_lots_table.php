<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_lots', function (Blueprint $table) {
            // always = 7/24 acik (varsayilan), custom = lot_working_hours tablosundaki haftalik saatler
            $table->string('working_hours_mode', 8)->default('always')->after('subscription_model');
        });
    }

    public function down(): void
    {
        Schema::table('parking_lots', function (Blueprint $table) {
            $table->dropColumn('working_hours_mode');
        });
    }
};
