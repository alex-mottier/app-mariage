<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lieu du mariage tel que le shell l'affiche (« Cully, Lavaux », tâche 18e) : texte libre facultatif. Colonne de
     * la table racine `weddings` (pas de `wedding_id`). La console plateforme l'écrira à la création (tâche 22).
     */
    public function up(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->string('venue', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn('venue');
        });
    }
};
