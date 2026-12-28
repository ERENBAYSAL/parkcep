<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Firmanın kendi yaptığı kayıt başvurusundaki kurumsal bilgiler. Platformun açtığı işletmelerde boş kalabilir. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('company_type', 20)->nullable()->after('status');
            $table->string('tax_office', 100)->nullable()->after('company_type');
            $table->string('tax_number', 11)->nullable()->index()->after('tax_office');
            $table->string('phone', 20)->nullable()->after('tax_number');
            $table->string('email', 190)->nullable()->after('phone');
            $table->string('city', 40)->nullable()->after('email');
            $table->string('district', 60)->nullable()->after('city');
            $table->string('address', 255)->nullable()->after('district');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropIndex(['tax_number']);
            $table->dropColumn(['company_type', 'tax_office', 'tax_number', 'phone', 'email', 'city', 'district', 'address']);
        });
    }
};
