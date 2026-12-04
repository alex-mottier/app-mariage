<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mise en ligne du site du mariage (tâche 30) : `null` = non publié, le sous-domaine répond comme un slug inconnu
     * (aucun oracle d'existence, S1/S3). Colonne de la table racine `weddings` ; jamais assignable en masse. Les mariages
     * existants restent non publiés : la publication (tâche 41) est un acte explicite.
     */
    public function up(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn('published_at');
        });
    }
};
