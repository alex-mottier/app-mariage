<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tâche 24e1 : `people.household_id` devient obligatoire (après le rattachement de la migration précédente). La clé
     * étrangère composite `(wedding_id, household_id)` reste en place.
     */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->uuid('household_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->uuid('household_id')->nullable()->change();
        });
    }
};
