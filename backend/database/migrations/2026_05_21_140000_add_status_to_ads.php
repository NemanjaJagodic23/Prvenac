<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected'])
                ->default('pending')
                ->after('type')
                ->index();
            $table->text('rejection_reason')->nullable()->after('status');
            $table->timestamp('moderated_at')->nullable()->after('rejection_reason');
            $table->foreignId('moderated_by')->nullable()->after('moderated_at')
                ->constrained('users')->nullOnDelete();
        });

        // Sve postojeće oglase smatraj odobrenim (da seeder podaci ostanu vidljivi)
        DB::table('ads')->update([
            'status'       => 'approved',
            'moderated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moderated_by');
            $table->dropColumn(['status', 'rejection_reason', 'moderated_at']);
        });
    }
};
