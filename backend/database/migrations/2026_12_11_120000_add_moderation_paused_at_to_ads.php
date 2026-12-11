<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // Kada je aktivan oglas skinut sa javnog prikaza zbog ponovne moderacije.
            // Pri odobravanju se paid_until (i sponsored_until) produžava za vreme čekanja.
            $table->timestamp('moderation_paused_at')->nullable()->after('free_launch_used_at');
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn('moderation_paused_at');
        });
    }
};
