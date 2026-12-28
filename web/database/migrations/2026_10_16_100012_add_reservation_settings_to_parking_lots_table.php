<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_lots', function (Blueprint $table) {
            $table->string('reservation_mode', 16)->default('flexible')->after('status');
            $table->unsignedSmallInteger('min_duration_minutes')->default(30)->after('reservation_mode');
            $table->unsignedInteger('max_duration_minutes')->default(1440)->after('min_duration_minutes');
            $table->json('fixed_durations')->nullable()->after('max_duration_minutes');
            $table->unsignedSmallInteger('grace_minutes')->default(15)->after('fixed_durations');
            $table->unsignedInteger('cancellation_cutoff_minutes')->default(60)->after('grace_minutes');
            $table->unsignedSmallInteger('max_advance_days')->default(30)->after('cancellation_cutoff_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('parking_lots', function (Blueprint $table) {
            $table->dropColumn([
                'reservation_mode', 'min_duration_minutes', 'max_duration_minutes', 'fixed_durations',
                'grace_minutes', 'cancellation_cutoff_minutes', 'max_advance_days',
            ]);
        });
    }
};
