<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Réponse d'une personne à un événement (tâche 32a) : une ligne par couple (événement, personne), le statut courant
     * (`yes` ou `no`). `answered_by_household_id` : le foyer de la session qui a répondu (jamais une valeur de la requête).
     * Aucune donnée de santé (S12). Clés étrangères composites `(wedding_id, …)` : un événement, une personne ou un foyer d'un
     * autre mariage ne peut pas être lié. L'historique des envois est dans `rsvp_submissions`.
     */
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('event_id');
            $table->uuid('person_id');
            $table->uuid('answered_by_household_id');
            $table->string('status', 8);
            $table->timestamps();

            $table->unique(['event_id', 'person_id']);
            $table->index(['wedding_id', 'person_id']);
            $table->index(['wedding_id', 'answered_by_household_id']);
            $table->foreign(['wedding_id', 'event_id'])->references(['wedding_id', 'id'])->on('events')->cascadeOnDelete();
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people')->cascadeOnDelete();
            $table->foreign(['wedding_id', 'answered_by_household_id'])->references(['wedding_id', 'id'])->on('households')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
