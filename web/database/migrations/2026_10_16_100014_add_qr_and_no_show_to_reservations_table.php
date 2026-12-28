<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->text('qr_token')->nullable()->after('cancel_reason');
            $table->string('qr_token_hash', 64)->nullable()->unique()->after('qr_token');
            $table->dateTime('qr_used_at')->nullable()->after('qr_token_hash');
            $table->dateTime('no_show_at')->nullable()->after('qr_used_at');
            $table->string('no_show_reason', 64)->nullable()->after('no_show_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['qr_token_hash']);
            $table->dropColumn(['qr_token', 'qr_token_hash', 'qr_used_at', 'no_show_at', 'no_show_reason']);
        });
    }
};
