<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\InvitationLinkIssuer;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : reprend le lien d'invitation actif d'un foyer fusionné dans le foyer gardé (57b). Si le foyer gardé n'a pas de
 * lien actif, le lien du foyer fusionné lui est rattaché (le QR déjà imprimé continue de fonctionner) ; sinon le lien du
 * foyer fusionné est révoqué (un seul lien actif par foyer) ; le déplacement comme la révocation sont journalisés (`invitation_link.moved`, identifiants seulement). Sans lien actif, ne change rien. Foyer inconnu ou d'un autre
 * mariage : `ModelNotFoundException` (404, S5). Jamais le jeton dans le journal (S2, m47).
 *
 * @throws ModelNotFoundException
 */
final readonly class MoveInvitationLink
{
    public function __construct(private InvitationLinkIssuer $links, private RecordAuditEvent $audit, private Atomically $atomically) {}

    public function __invoke(User $actor, string $fromHouseholdId, string $toHouseholdId): void
    {
        ($this->atomically)(function () use ($actor, $fromHouseholdId, $toHouseholdId): void {
            $from = $this->links->household($fromHouseholdId);
            $to = $this->links->household($toHouseholdId);
            $link = $this->links->activeLink($from);

            if ($link === null) {
                return;
            }

            if ($this->links->activeLink($to) === null) {
                $link->forceFill(['household_id' => $to->id])->save();
                ($this->audit)(AuditAction::InvitationLinkMoved, $actor, $to, ['from_household_id' => $from->id]);

                return;
            }

            $this->links->revoke($from);
            ($this->audit)(AuditAction::InvitationLinkRevoked, $actor, $from);
        });
    }
}
