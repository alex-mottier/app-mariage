<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Racine du multi-mariages (S5) : la seule table métier sans `wedding_id`. Les autres colonnes (prénoms, date,
     * fuseau, devise, statut…) arrivent avec les tâches qui les utilisent.
     *
     * Index unique sensible à la casse : `App\Support\Hosts\Slug` n'accepte que des minuscules (un nom d'hôte est
     * insensible à la casse), donc aucune variante de casse d'un slug valide ne peut exister ; pas d'index fonctionnel
     * `lower(slug)` nécessaire, et le même schéma vaut pour SQLite et PostgreSQL.
     */
    public function up(): void
    {
        Schema::create('weddings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 63)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weddings');
    }
};
