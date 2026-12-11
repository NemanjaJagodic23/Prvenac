<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // When an active ad was taken off public view because of re-moderation.
            // On approval, paid_until (and sponsored_until) is extended by the waiting time.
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
