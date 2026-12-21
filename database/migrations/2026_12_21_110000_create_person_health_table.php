<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allergies d'une personne (34b1, S12) : table dédiée, séparée de `people` pour que la fiche de la personne, ses exports
     * et ses requêtes courantes ne touchent jamais la santé. Une ligne par personne ; la valeur est chiffrée par le cast
     * `HealthEncrypted` (clé `HEALTH_KEY`). Effacer vide la colonne et garde la ligne. La clé composite
     * `(wedding_id, person_id)` interdit une personne d'un autre mariage ; la suppression définitive de la personne
     * (`forceDelete`) emporte sa santé par la cascade, comme ses consentements.
     */
    public function up(): void
    {
        Schema::create('person_health', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('person_id');
            $table->text('allergies')->nullable();
            $table->timestamps();

            $table->unique('person_id');
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_health');
    }
};
