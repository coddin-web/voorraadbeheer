<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'lots',
            function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->string('make')->nullable();
                $table->string('model')->nullable();
                $table->unsignedSmallInteger('build_year')->nullable();
                $table->unsignedInteger('mileage_km')->nullable();
                $table->unsignedInteger('starting_price_cents')->nullable();
                $table->timestamp('closes_at')->nullable();
                $table->timestamps();
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('lots');
    }
};
