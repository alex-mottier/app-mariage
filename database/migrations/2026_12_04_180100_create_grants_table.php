<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissions accordées à une personne **ou** à un groupe (S9), en plus du préréglage de l'appartenance. Le sujet est
     * `person_id` ou `group_id` (exactement un, vérifié par le modèle) ; les clés composites `(wedding_id, …)` interdisent
     * un sujet d'un autre mariage. `permission` est une valeur du catalogue (`Permission`), `source` l'origine, `locked`
     * un grant que son titulaire ne peut pas retirer lui-même (règles d'octroi : tâche 20).
     */
    public function up(): void
    {
        Schema::create('grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('person_id')->nullable();
            $table->uuid('group_id')->nullable();
            $table->string('permission', 64);
            $table->string('source', 32);
            $table->boolean('locked')->default(false);
            $table->timestamps();

            $table->unique(['wedding_id', 'person_id', 'permission']);
            $table->unique(['wedding_id', 'group_id', 'permission']);
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people')->cascadeOnDelete();
            $table->foreign(['wedding_id', 'group_id'])->references(['wedding_id', 'id'])->on('groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grants');
    }
};
