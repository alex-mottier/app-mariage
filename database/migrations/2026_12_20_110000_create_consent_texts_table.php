<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Textes de consentement versionnés (44b, C2) : catalogue de la plateforme, commun à tous les mariages (aucune donnée
     * d'un mariage, donc pas de `wedding_id`). Une ligne = une version exacte d'un texte pour une finalité ; elle ne se
     * modifie ni ne se supprime jamais (un changement de texte = une nouvelle version), pour prouver plus tard ce qu'une
     * personne a accepté. `body_hash` (SHA-256 du texte) permet de comparer sans relire le texte. La table `consents`
     * (qui a accepté quelle version) vient avec la tâche 34.
     */
    public function up(): void
    {
        Schema::create('consent_texts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('purpose', 64);
            $table->unsignedInteger('version');
            $table->text('body');
            $table->string('body_hash', 64);
            $table->timestamp('published_at');

            $table->unique(['purpose', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_texts');
    }
};
