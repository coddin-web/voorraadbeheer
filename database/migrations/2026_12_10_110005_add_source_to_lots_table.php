<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A lot remembers the auction platform it came from and its id there, so importing the same
     * purchase again updates the lot instead of adding a duplicate.
     */
    public function up(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->string('platform')->nullable()->after('id');
                $table->string('external_id')->nullable()->after('platform');
                $table->unique(['platform', 'external_id']);
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->dropUnique(['platform', 'external_id']);
                $table->dropColumn(['platform', 'external_id']);
            },
        );
    }
};
