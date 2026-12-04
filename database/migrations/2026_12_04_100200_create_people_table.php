<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Personne d'un mariage (marié, invité, témoin) : schéma minimal, complété par la tâche 24 (adulte ou enfant,
     * contact, régime chiffré). Les clés étrangères composites `(wedding_id, household_id)` interdisent un foyer d'un
     * autre mariage (relecture sécurité tâche 16, m3).
     */
    public function up(): void
    {
        Schema::create('people', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('household_id')->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['wedding_id', 'id']);
            $table->foreign(['wedding_id', 'household_id'])->references(['wedding_id', 'id'])->on('households');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('people');
    }
};
