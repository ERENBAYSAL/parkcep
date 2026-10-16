<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('customer')->index()->after('password');
            $table->foreignId('business_id')->nullable()->after('role')
                ->constrained('businesses')->restrictOnDelete();
            $table->boolean('is_active')->default(true)->after('business_id');
            $table->timestamp('activated_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['role', 'is_active', 'activated_at']);
        });
    }
};
