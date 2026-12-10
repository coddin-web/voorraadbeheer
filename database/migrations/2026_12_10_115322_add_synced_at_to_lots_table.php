<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every import confirms a lot again. A lot whose platform stopped listing it keeps an old
     * date, so it stands out without being deleted.
     */
    public function up(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->timestamp('synced_at')->nullable()->after('closes_at');
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->dropColumn('synced_at');
            },
        );
    }
};
