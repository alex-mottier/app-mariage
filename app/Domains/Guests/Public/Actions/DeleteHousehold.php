<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Models\User;
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : supprime (suppression douce, réversible) un foyer du mariage du contexte et ses membres ; son lien d'invitation actif est révoqué (il cesserait sinon de fonctionner sans journal). Un foyer inconnu ou d'un
 * autre mariage lève `ModelNotFoundException` (404, S5). Journalisé : le foyer pour sujet, le nombre de membres en `meta`,
 * jamais un nom ni un contact (S12).
 *
 * @throws ModelNotFoundException
 */
final readonly class DeleteHousehold
{
    public function __construct(private Atomically $atomically, private RecordAuditEvent $audit, private RevokeInvitationLink $revokeLink) {}

    public function __invoke(User $actor, string $householdId): void
    {
        ($this->atomically)(function () use ($actor, $householdId): void {
            $household = Household::query()->findOrFail($householdId);
            $members = $household->people()->get();

            foreach ($members as $person) {
                $person->delete();
            }

            ($this->revokeLink)($actor, $householdId);
            $household->delete();

            ($this->audit)(AuditAction::HouseholdDeleted, $actor, $household, ['members' => $members->count()]);
        });
    }
}
