<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\AccountInvitation;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use Illuminate\Support\Facades\Date;

/**
 * Action : révoque les liens d'accès encore en attente qui visent l'une des personnes données (S9, m191). À appeler dans la
 * transaction qui supprime ces personnes : sans cela, le lien resterait utilisable et rejoindrait le mariage avec le seul
 * préréglage, sans la personne que l'invitant avait choisie. Ne touche ni aux liens acceptés, ni aux liens déjà révoqués, ni aux liens déjà expirés (m357 : rien à révoquer, et le journal les a déjà vus),
 * ne lit jamais un jeton. Chaque lien réellement révoqué
 * est inscrit au journal (`AccessLinkAutoRevoked`, distinct du « remplacé par un nouveau »), sans acteur : la suppression de la personne
 * en est la cause ; seul le préréglage est noté, jamais le jeton. Borné par le mariage du contexte (fail-closed sans contexte).
 */
final readonly class RevokeAccessLinksForPeople
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * @param  list<string>  $personIds
     */
    public function __invoke(array $personIds): void
    {
        if ($personIds === []) {
            return;
        }

        $now = Date::now();

        $open = AccountInvitation::query()->whereIn('person_id', $personIds)->whereNull('consumed_at')->whereNull('revoked_at')
            ->where('expires_at', '>', $now)->get();

        foreach ($open as $invitation) {
            // Conditional write: a link accepted or revoked meanwhile is neither touched nor audited.
            $won = AccountInvitation::query()->whereKey($invitation->id)->whereNull('consumed_at')->whereNull('revoked_at')
                ->where('expires_at', '>', $now)->update(['revoked_at' => $now, 'updated_at' => $now]);

            if ($won === 1) {
                ($this->audit)(AuditAction::AccessLinkAutoRevoked, null, $invitation, ['preset' => $invitation->preset]);
            }
        }
    }
}
