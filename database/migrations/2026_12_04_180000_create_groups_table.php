<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Groupes de personnes d'un mariage, socle minimal pour que des grants puissent viser un groupe (tâche 19) ; la tâche
     * 26 ajoute l'interface et l'ajout en masse. Clés étrangères composites `(wedding_id, …)` : un groupe ne contient
     * qu'une personne du même mariage.
     */
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->string('name');
            $table->timestamps();

            $table->unique(['wedding_id', 'id']);
        });

        Schema::create('group_person', function (Blueprint $table): void {
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('group_id');
            $table->uuid('person_id');
            $table->timestamps();

            $table->primary(['group_id', 'person_id']);
            $table->foreign(['wedding_id', 'group_id'])->references(['wedding_id', 'id'])->on('groups')->cascadeOnDelete();
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_person');
        Schema::dropIfExists('groups');
    }
};
