<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_pricing_rules', function (Blueprint $table) {
            $table->string('currency', 3)->default('RSD')->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('ad_pricing_rules', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
