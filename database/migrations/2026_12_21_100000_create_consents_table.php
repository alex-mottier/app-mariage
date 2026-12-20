<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consentements recueillis (34a, S12) : « cette personne a accepté cette version exacte d'un texte, à cette date ».
     * C'est une preuve : elle ne se réécrit jamais. Garde en base (dernier filet si le code est contourné) :
     * - `consent_texts` : `UPDATE`, `DELETE` (et `TRUNCATE` sous Postgres) refusés ;
     * - `consents` : `UPDATE` refusé ; `DELETE` refusé tant que la personne existe encore. Seule la suppression de la
     *   personne, par la cascade de la clé étrangère, efface ses consentements : le déclencheur `BEFORE DELETE` voit alors
     *   la personne déjà supprimée (vérifié par test sur SQLite et sur Postgres).
     * Le texte est lié en `restrictOnDelete` : une version acceptée ne peut pas disparaître.
     */
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wedding_id')->constrained('weddings');
            $table->uuid('person_id');
            $table->foreignUuid('consent_text_id')->constrained('consent_texts')->restrictOnDelete();
            $table->timestamp('given_at');

            $table->index(['wedding_id', 'person_id']);
            $table->foreign(['wedding_id', 'person_id'])->references(['wedding_id', 'id'])->on('people')->cascadeOnDelete();
        });

        // `CREATE OR REPLACE` : `migrate:fresh` supprime les tables (et leurs déclencheurs) mais pas les fonctions.
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION consent_texts_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'consent_texts_immutable: a published consent text is never modified or deleted';
                END $$;

                CREATE TRIGGER consent_texts_immutable BEFORE UPDATE OR DELETE ON consent_texts
                    FOR EACH ROW EXECUTE FUNCTION consent_texts_immutable();

                CREATE OR REPLACE FUNCTION consents_guard() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'UPDATE' THEN
                        RAISE EXCEPTION 'consents_immutable: a consent is never modified';
                    END IF;
                    IF EXISTS (SELECT 1 FROM people WHERE id = OLD.person_id AND wedding_id = OLD.wedding_id) THEN
                        RAISE EXCEPTION 'consents_immutable: a consent is erased only with its person';
                    END IF;
                    RETURN OLD;
                END $$;

                CREATE TRIGGER consents_guard BEFORE UPDATE OR DELETE ON consents
                    FOR EACH ROW EXECUTE FUNCTION consents_guard();

                -- `TRUNCATE` ne passe pas par les déclencheurs de ligne (et `truncate()` de Laravel ajoute `cascade`).
                CREATE OR REPLACE FUNCTION consent_texts_no_truncate() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'consent_texts_immutable: a published consent text is never truncated';
                END $$;

                CREATE TRIGGER consent_texts_no_truncate BEFORE TRUNCATE ON consent_texts
                    FOR EACH STATEMENT EXECUTE FUNCTION consent_texts_no_truncate();

                CREATE OR REPLACE FUNCTION consents_no_truncate() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'consents_immutable: consents are never truncated';
                END $$;

                CREATE TRIGGER consents_no_truncate BEFORE TRUNCATE ON consents
                    FOR EACH STATEMENT EXECUTE FUNCTION consents_no_truncate();
                SQL);

            return;
        }

        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared(
                "CREATE TRIGGER consent_texts_immutable_{$event} BEFORE {$event} ON consent_texts "
                ."BEGIN SELECT RAISE(ABORT, 'consent_texts_immutable'); END",
            );
        }

        DB::unprepared("CREATE TRIGGER consents_no_update BEFORE UPDATE ON consents BEGIN SELECT RAISE(ABORT, 'consents_immutable'); END");
        DB::unprepared(
            'CREATE TRIGGER consents_no_delete_while_person_exists BEFORE DELETE ON consents '
            .'WHEN EXISTS (SELECT 1 FROM people WHERE id = OLD.person_id AND wedding_id = OLD.wedding_id) '
            ."BEGIN SELECT RAISE(ABORT, 'consents_immutable'); END",
        );
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER consent_texts_immutable ON consent_texts; DROP FUNCTION consent_texts_immutable();');
            DB::unprepared('DROP TRIGGER consents_guard ON consents; DROP FUNCTION consents_guard();');
            DB::unprepared('DROP TRIGGER consent_texts_no_truncate ON consent_texts; DROP FUNCTION consent_texts_no_truncate();');
            DB::unprepared('DROP TRIGGER consents_no_truncate ON consents; DROP FUNCTION consents_no_truncate();');
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS consent_texts_immutable_UPDATE; DROP TRIGGER IF EXISTS consent_texts_immutable_DELETE;');
        }

        Schema::dropIfExists('consents');
    }
};
