<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tâche 32d (A1, m170) : l'index unique sur `plus_one_of` comptait aussi les lignes supprimées en douceur ; un +1 retiré par
     * un autre chemin que `SetCompanion` (les mariés, dans le back-office) empêchait d'en saisir un nouveau (`QueryException`).
     * L'unicité ne porte plus que sur les lignes vivantes : au plus un +1 vivant par personne. Index partiel, géré par SQLite
     * et PostgreSQL.
     */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropUnique(['plus_one_of']);
        });

        DB::statement('CREATE UNIQUE INDEX people_plus_one_of_unique ON people (plus_one_of) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        // Un +1 supprimé en douceur ne garde pas son lien : l'index unique complet ne le supporterait pas.
        DB::statement('UPDATE people SET plus_one_of = NULL WHERE deleted_at IS NOT NULL');
        DB::statement('DROP INDEX people_plus_one_of_unique');

        Schema::table('people', function (Blueprint $table): void {
            $table->unique('plus_one_of');
        });
    }
};
