<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Autorola shows the price Cars24 paid for a purchase but not the auction's starting price,
     * so the purchase price gets its own column next to the starting price.
     */
    public function up(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->unsignedInteger('purchase_price_cents')->nullable()->after('starting_price_cents');
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->dropColumn('purchase_price_cents');
            },
        );
    }
};
