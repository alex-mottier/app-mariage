<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Événement d'un mariage (tâche 27a) : cérémonie, dîner… `starts_at` et `ends_at` sont une heure « murale » (celle du lieu,
     * sans fuseau) et restent vides tant que les mariés ne les ont pas précisés. `rsvp_enabled` : les réponses sont ouvertes.
     * `unique(wedding_id, id)` sert de cible aux clés étrangères composites des tâches suivantes (invitations par événement).
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('name', 120);
            $table->string('venue', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('rsvp_enabled')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['wedding_id', 'id']);
            $table->index(['wedding_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
