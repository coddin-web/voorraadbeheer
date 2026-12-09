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
            'vehicles',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->string('stock_number')->unique();
                $table->string('make');
                $table->string('model');
                $table->unsignedSmallInteger('build_year');
                $table->unsignedInteger('mileage_km');
                $table->string('fuel_type');
                $table->string('colour')->nullable();
                $table->unsignedInteger('purchase_price_cents');
                $table->unsignedInteger('asking_price_cents');
                $table->string('status')->default('in_stock')->index();
                $table->timestamp('listed_at');
                $table->timestamp('sold_at')->nullable();
                $table->timestamp('stale_since')->nullable();
                $table->timestamps();
            },
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
