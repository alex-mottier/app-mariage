<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Access\Public\Actions\GrantPermission;
use App\Domains\Access\Public\Actions\RevokeAccessLinksForPeople;
use App\Domains\Access\Public\Actions\RevokeInvitationLink;
use App\Domains\Access\Public\Queries\ListAccountLinkedPeople;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Public\Exceptions\HouseholdDeletionRefused;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : supprime (suppression douce, réversible) un foyer du mariage du contexte et ses membres ; son lien d'invitation actif est révoqué, ainsi que les liens d'accès co-organisateur en attente qui visent ses membres (m191) (il cesserait sinon de fonctionner sans journal). Un foyer inconnu ou d'un
 * autre mariage lève `ModelNotFoundException` (404, S5). Journalisé : le foyer pour sujet, le nombre de membres en `meta`,
 * jamais un nom ni un contact (S12).
 *
 * Un foyer dont une personne est liée à un compte du mariage n'est jamais supprimé (m72, S9) : le résolveur ignore les
 * personnes supprimées, donc les grants de leurs groupes cesseraient de s'appliquer sans `team.manage` ni refus journalisé.
 * Le contrôle se fait dans la transaction, le refus (`HouseholdDeleteRefused`, règle seulement) est journalisé après son
 * annulation (m45).
 *
 * @throws ModelNotFoundException
 * @throws HouseholdDeletionRefused
 */
final readonly class DeleteHousehold
{
    public function __construct(private SerializedPerWedding $serialized, private RecordAuditEvent $audit, private RevokeInvitationLink $revokeLink, private ListAccountLinkedPeople $linked, private RevokeAccessLinksForPeople $revokeAccessLinks) {}

    public function __invoke(User $actor, string $householdId): void
    {
        try {
            ($this->serialized)(GrantPermission::LOCK, fn () => $this->delete($actor, $householdId));
        } catch (HouseholdDeletionRefused $refused) {
            ($this->audit)(AuditAction::HouseholdDeleteRefused, $actor, meta: ['rule' => 'linked_account']);

            throw $refused;
        }
    }

    private function delete(User $actor, string $householdId): void
    {
        $household = Household::query()->findOrFail($householdId);
        $members = $household->people()->get();

        if (($this->linked)(array_values($members->map(fn (Person $person): string => $person->id)->all())) !== []) {
            throw HouseholdDeletionRefused::linkedAccount();
        }

        foreach ($members as $person) {
            $person->delete();
        }

        ($this->revokeAccessLinks)(array_values($members->map(fn (Person $person): string => $person->id)->all()));

        ($this->revokeLink)($actor, $householdId);
        $household->delete();

        ($this->audit)(AuditAction::HouseholdDeleted, $actor, $household, ['members' => $members->count()]);
    }
}
