<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Foyer d'un mariage (S5) : schéma minimal, complété par la tâche 24 (adresse, relances). `unique(wedding_id, id)`
     * sert de cible aux clés étrangères composites : une personne ne peut pointer que vers un foyer du **même** mariage.
     */
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['wedding_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('households');
    }
};
