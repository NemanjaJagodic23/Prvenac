<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Konvertuj postojeće RSD cene u EUR (kurs ~117)
        DB::table('ad_pricing_rules')
            ->where('currency', 'RSD')
            ->update([
                'price' => DB::raw('ROUND(price / 117, 2)'),
            ]);

        Schema::table('ad_pricing_rules', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }

    public function down(): void
    {
        Schema::table('ad_pricing_rules', function (Blueprint $table) {
            $table->string('currency', 3)->default('EUR')->after('price');
        });
    }
};
