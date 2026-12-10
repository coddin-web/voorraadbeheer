<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every column the lots table can be sorted by gets its own index, so a page of sorted lots
     * can be read from the index instead of sorting the whole table as it grows.
     */
    public function up(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->index('build_year');
                $table->index('mileage_km');
                $table->index('starting_price_cents');
                $table->index('purchase_price_cents');
                $table->index('closes_at');
                $table->index('synced_at');
                $table->index('created_at');
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->dropIndex(['build_year']);
                $table->dropIndex(['mileage_km']);
                $table->dropIndex(['starting_price_cents']);
                $table->dropIndex(['purchase_price_cents']);
                $table->dropIndex(['closes_at']);
                $table->dropIndex(['synced_at']);
                $table->dropIndex(['created_at']);
            },
        );
    }
};
