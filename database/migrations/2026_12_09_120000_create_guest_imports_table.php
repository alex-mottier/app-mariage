<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Imports d'invités d'un mariage (tâche 25). Un import passe par `staged` (fichier reçu et contrôlé, aperçu prêt),
     * `queued` (correspondance validée, job expédié), `processing`, puis `done` ou `failed`. Le fichier reçu (`payload`, en
     * base 64) et son aperçu (`headers`, `preview`) sont des données de personnes : ils sont effacés dès la fin du
     * traitement ; seuls restent les compteurs et les numéros de ligne refusés (`problems`), jamais un nom ni un contact (S12).
     * `created_by` n'a pas de clé étrangère : l'historique survit à la suppression du compte.
     */
    public function up(): void
    {
        Schema::create('guest_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('created_by', 36)->nullable();
            $table->string('status', 16);
            $table->string('format', 8);
            $table->text('payload')->nullable();
            $table->json('headers')->nullable();
            $table->json('preview')->nullable();
            $table->unsignedInteger('row_count');
            $table->boolean('has_header')->default(true);
            $table->json('mapping')->nullable();
            $table->unsignedInteger('households_created')->default(0);
            $table->unsignedInteger('people_created')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->json('problems')->nullable();
            $table->string('failure_reason', 32)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['wedding_id', 'id']);
            $table->index(['wedding_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_imports');
    }
};
