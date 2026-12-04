<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissions accordées à une personne **ou** à un groupe (S9), en plus du préréglage de l'appartenance. Le sujet est
     * `person_id` ou `group_id` (exactement un, vérifié par le modèle et par la base) ; les clés composites `(wedding_id, …)` interdisent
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

        // Dernier filet si le garde du modèle est contourné (mise à jour de masse, `insert`, `saveQuietly`) : exactement
        // un sujet. SQLite ne peut pas ajouter de CHECK après coup : deux déclencheurs équivalents (tests).
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE grants ADD CONSTRAINT grants_exactly_one_subject CHECK (num_nonnulls(person_id, group_id) = 1)');
        } else {
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::statement(
                    "CREATE TRIGGER grants_exactly_one_subject_{$event} BEFORE {$event} ON grants "
                    .'WHEN (NEW.person_id IS NULL) = (NEW.group_id IS NULL) '
                    ."BEGIN SELECT RAISE(ABORT, 'grants_exactly_one_subject'); END",
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grants');
    }
};
