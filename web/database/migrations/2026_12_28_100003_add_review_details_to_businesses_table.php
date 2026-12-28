<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** İşletme başvurusunun sonucu: kim, ne zaman inceledi ve ret gerekçesi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dateTime('reviewed_at')->nullable()->after('address');
            $table->foreignId('reviewed_by_id')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable()->after('reviewed_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by_id');
            $table->dropColumn(['reviewed_at', 'review_note']);
        });
    }
};
