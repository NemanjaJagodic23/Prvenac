<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_pricing_rules', function (Blueprint $table) {
            $table->json('days_of_week')->nullable()->after('day_of_week');
        });

        // Migration: copy day_of_week (a single number) into days_of_week ([number])
        DB::table('ad_pricing_rules')
            ->whereNotNull('day_of_week')
            ->orderBy('id')
            ->each(function ($row) {
                DB::table('ad_pricing_rules')
                    ->where('id', $row->id)
                    ->update(['days_of_week' => json_encode([(int) $row->day_of_week])]);
            });
    }

    public function down(): void
    {
        Schema::table('ad_pricing_rules', function (Blueprint $table) {
            $table->dropColumn('days_of_week');
        });
    }
};
