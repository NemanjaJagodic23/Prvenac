<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained()->cascadeOnDelete();
            $table->string('label')->nullable();
            // 0=ned, 1=pon, 2=uto, 3=sre, 4=čet, 5=pet, 6=sub
            $table->tinyInteger('day_of_week')->unsigned()->nullable();
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->unsignedInteger('guest_min')->nullable();
            $table->unsignedInteger('guest_max')->nullable();
            $table->enum('price_type', ['flat', 'per_guest'])->default('flat');
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_pricing_rules');
    }
};
