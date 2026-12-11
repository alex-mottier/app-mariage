<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tâche 32c1 : le +1. `plus_one_allowed` : la personne a le droit d'être accompagnée (par personne). `plus_one_of` : cette
     * personne est le +1 de celle-là, dans le même mariage (clé composite) et le même foyer : la clé étrangère
     * `(wedding_id, household_id, plus_one_of)` vise un triplet unique de `people`, donc la base refuse un +1 d'un autre
     * foyer. Au plus un +1 par personne (unique sur `plus_one_of`). Le droit et le lien sont posés par des Actions, jamais
     * par la demande.
     */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->boolean('plus_one_allowed')->default(false);
            $table->uuid('plus_one_of')->nullable();

            $table->unique(['wedding_id', 'household_id', 'id']);
            $table->unique('plus_one_of');
            $table->foreign(['wedding_id', 'household_id', 'plus_one_of'])->references(['wedding_id', 'household_id', 'id'])->on('people');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropForeign(['wedding_id', 'household_id', 'plus_one_of']);
            $table->dropUnique(['plus_one_of']);
            $table->dropUnique(['wedding_id', 'household_id', 'id']);
            $table->dropColumn(['plus_one_allowed', 'plus_one_of']);
        });
    }
};
