<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            $table->foreignId('subscription_id')->nullable()->after('reservation_id')
                ->constrained('subscriptions')->restrictOnDelete();
            // Girisin yapildigi andaki abonelik bitisi: abonelik kapsami bu ana kadardir.
            $table->dateTime('subscription_covered_until')->nullable()->after('subscription_id');
        });
    }

    public function down(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subscription_id');
            $table->dropColumn('subscription_covered_until');
        });
    }
};
