<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Socle des invités (tâche 24a) : une personne est adulte ou enfant (`kind`, adulte par défaut) et peut avoir un
     * contact ; le foyer porte son propre contact (une adresse pour toute la famille). Le régime alimentaire (chiffré, S12)
     * n'est pas ici : il vient avec sa propre tâche. L'index `(wedding_id, household_id)` sert la liste d'un foyer et le
     * regroupement de la liste des invités.
     */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->string('kind')->default('adult');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();

            $table->index(['wedding_id', 'household_id']);
        });

        Schema::table('households', function (Blueprint $table): void {
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropIndex(['wedding_id', 'household_id']);
            $table->dropColumn(['kind', 'email', 'phone']);
        });

        Schema::table('households', function (Blueprint $table): void {
            $table->dropColumn(['email', 'phone']);
        });
    }
};
