<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_lots', function (Blueprint $table) {
            // none | fixed_percent | prorated. Varsayilan: %100 sabit oran (tam iade) = onceki davranis.
            $table->string('subscription_refund_mode', 16)->default('fixed_percent')->after('working_hours_mode');
            $table->unsignedTinyInteger('subscription_refund_percent')->default(100)->after('subscription_refund_mode');
        });
    }

    public function down(): void
    {
        Schema::table('parking_lots', function (Blueprint $table) {
            $table->dropColumn(['subscription_refund_mode', 'subscription_refund_percent']);
        });
    }
};
