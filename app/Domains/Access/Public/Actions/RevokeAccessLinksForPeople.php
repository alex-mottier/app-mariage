<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccountInvitation;
use Illuminate\Support\Facades\Date;

/**
 * Action : révoque les liens d'accès encore en attente qui visent l'une des personnes données (S9, m191). À appeler dans la
 * transaction qui supprime ces personnes : sans cela, le lien resterait utilisable et rejoindrait le mariage avec le seul
 * préréglage, sans la personne que l'invitant avait choisie. Ne touche ni aux liens acceptés ni aux liens déjà révoqués,
 * ne lit jamais un jeton. Borné par le mariage du contexte (fail-closed sans contexte).
 */
final readonly class RevokeAccessLinksForPeople
{
    /**
     * @param  list<string>  $personIds
     */
    public function __invoke(array $personIds): void
    {
        if ($personIds === []) {
            return;
        }

        $now = Date::now();

        AccountInvitation::query()
            ->whereIn('person_id', $personIds)
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'updated_at' => $now]);
    }
}
