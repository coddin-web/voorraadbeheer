<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Some purchases are paid in another currency than the euro. The purchase price is always
     * stored in euros, and these columns keep the original price and the exchange rate of the
     * trade date, so every conversion can be checked afterwards.
     */
    public function up(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->unsignedBigInteger('original_purchase_price_cents')->nullable()->after('purchase_price_cents');
                $table->char('original_currency', 3)->nullable()->after('original_purchase_price_cents');
                $table->decimal('exchange_rate', 18, 8)->nullable()->after('original_currency');
                $table->date('exchange_rate_date')->nullable()->after('exchange_rate');
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->dropColumn(['original_purchase_price_cents', 'original_currency', 'exchange_rate', 'exchange_rate_date']);
            },
        );
    }
};
