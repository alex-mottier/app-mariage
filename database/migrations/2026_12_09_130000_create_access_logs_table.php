<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Journal des accès d'un foyer (tâche 28b, S1) : ouverture du lien, aperçu d'une messagerie, réponse envoyée.
     * Données minimales : ni jeton ni empreinte (S2), ni adresse IP, ni `User-Agent` brut ; seul le nom de l'agent
     * d'aperçu reconnu est gardé. Table en ajout seul, purgée selon `compliance.retention.access_logs` (P90D, ancre
     * `created_at`, purge en tâche 46a).
     */
    public function up(): void
    {
        Schema::create('access_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('household_id');
            $table->string('kind', 16);
            $table->string('agent', 32)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['wedding_id', 'household_id'])->references(['wedding_id', 'id'])->on('households')->cascadeOnDelete();
            $table->unique(['wedding_id', 'id']);
            $table->index(['wedding_id', 'household_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_logs');
    }
};
