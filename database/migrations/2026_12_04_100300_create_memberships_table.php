<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Appartenance d'un compte à un mariage (S9, S11). Une seule par couple (mariage, compte). `person_id` relie le
     * compte à sa fiche personne **du même mariage** (clé composite). `preset` est le préréglage de départ ; les
     * permissions fines arrivent avec la tâche 19.
     */
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('person_id')->nullable();
            $table->string('preset', 32);
            $table->timestamps();

            $table->unique(['wedding_id', 'user_id']);
            // Une personne = au plus un compte (les NULL ne se comparent pas : plusieurs appartenances sans fiche).
            $table->unique(['wedding_id', 'person_id']);
            $table->index('user_id');
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
