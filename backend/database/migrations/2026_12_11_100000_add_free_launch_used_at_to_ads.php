<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // Kada je oglas iskoristio besplatno lansiranje (jednom po oglasu)
            $table->timestamp('free_launch_used_at')->nullable()->after('sponsored_until');
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn('free_launch_used_at');
        });
    }
};
