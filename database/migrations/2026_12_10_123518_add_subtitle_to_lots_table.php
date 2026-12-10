<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The title only holds the make and model; the subtitle holds the rest of the description,
     * such as the engine, fuel and gearbox. A text column, because it can exceed 255 characters.
     */
    public function up(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->text('subtitle')->nullable()->after('title');
            },
        );
    }

    public function down(): void
    {
        Schema::table(
            'lots',
            function (Blueprint $table): void {
                $table->dropColumn('subtitle');
            },
        );
    }
};
