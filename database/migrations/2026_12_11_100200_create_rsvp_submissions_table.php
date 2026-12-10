<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Journal des envois de réponses (tâche 32a, S12) : une ligne par envoi, en ajout seul (ni mise à jour ni suppression par
     * le modèle). `answers` : liste de `{person_id, event_id, status}` (identifiants et statut seulement). Jamais d'allergie,
     * de régime ni de texte libre : le journal ne reçoit que ce que l'Action `SubmitRsvp` construit elle-même.
     */
    public function up(): void
    {
        Schema::create('rsvp_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('household_id');
            $table->json('answers');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['wedding_id', 'household_id'])->references(['wedding_id', 'id'])->on('households')->cascadeOnDelete();
            $table->unique(['wedding_id', 'id']);
            $table->index(['wedding_id', 'household_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rsvp_submissions');
    }
};
