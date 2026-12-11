<?php

declare(strict_types=1);

use App\Domains\Core\Internal\Wedding;
use App\Domains\Guests\Public\Actions\AttachPeopleToOwnHousehold;
use App\Support\Tenancy\WeddingContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tâche 24e1 : tout invité a un foyer. Chaque personne sans foyer (supprimées en douceur comprises) reçoit un foyer à son
     * nom, mariage par mariage dans `WeddingContext::run` ; la contrainte `NOT NULL` suit dans la migration suivante.
     * Idempotent : sans personne sans foyer, rien n'est écrit.
     */
    public function up(): void
    {
        $context = app(WeddingContext::class);
        $attach = app(AttachPeopleToOwnHousehold::class);

        // Le modèle `Wedding` refuse de lister les mariages (S5) : les identifiants se lisent dans la table, le modèle se charge par `id`.
        foreach (DB::table('weddings')->orderBy('id')->pluck('id') as $id) {
            $context->run(Wedding::query()->whereKey($id)->firstOrFail(), fn (): int => $attach());
        }
    }

    public function down(): void
    {
        // Les foyers créés restent : on ne sait plus lesquels l'étaient par le rattachement.
    }
};
