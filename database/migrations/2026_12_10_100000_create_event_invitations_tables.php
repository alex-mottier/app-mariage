<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Qui est invité à quoi (tâche 27b). `event_group_invitations` : un groupe est convié à un événement. `event_person_exceptions` :
     * une personne précise est invitée en plus (`invited` vrai) ou n'est pas invitée (`invited` faux) malgré son groupe. Clés
     * étrangères composites `(wedding_id, …)` : un événement, un groupe ou une personne d'un autre mariage ne peut pas être lié.
     * Une ligne par couple (unique) ; la suppression du groupe ou de la personne emporte ses lignes.
     */
    public function up(): void
    {
        Schema::create('event_group_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('event_id');
            $table->uuid('group_id');
            $table->timestamps();

            $table->unique(['event_id', 'group_id']);
            $table->index(['wedding_id', 'group_id']);
            $table->foreign(['wedding_id', 'event_id'])->references(['wedding_id', 'id'])->on('events')->cascadeOnDelete();
            $table->foreign(['wedding_id', 'group_id'])->references(['wedding_id', 'id'])->on('groups')->cascadeOnDelete();
        });

        Schema::create('event_person_exceptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('event_id');
            $table->uuid('person_id');
            $table->boolean('invited');
            $table->timestamps();

            $table->unique(['event_id', 'person_id']);
            $table->index(['wedding_id', 'person_id']);
            $table->foreign(['wedding_id', 'event_id'])->references(['wedding_id', 'id'])->on('events')->cascadeOnDelete();
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_person_exceptions');
        Schema::dropIfExists('event_group_invitations');
    }
};
