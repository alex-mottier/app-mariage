<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Membership;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Data\IssuedAccessLink;
use App\Domains\Access\Public\Exceptions\AccessLinkRefused;
use App\Domains\Access\Public\MembershipPreset;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Person;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use DateInterval;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;

/**
 * Action : un gestionnaire d'équipe invite un co-organisateur par un lien d'accès à usage unique (S1, S9). Ce que l'on
 * vérifie ici, sous le verrou `team` du mariage (les droits de l'invitant sont relus sous le verrou, m150) :
 *
 * - l'invitant a `team.manage` (m318) ;
 * - le préréglage est dans la liste blanche `CoOrganizer` / `CoOrganizerWithBudget` : jamais `Couple`, quels que soient les
 *   droits de l'invitant (m270) ;
 * - le préréglage ne dépasse pas les droits de l'invitant (`budget.view` pour `CoOrganizerWithBudget`) ;
 * - si le lien vise une personne du mariage (elle a toujours un foyer, jamais créée ici) : elle n'est liée à aucun compte, et
 *   ses droits effectifs (préréglage plus grants plus groupes) sont tous détenus par l'invitant (m191 : un membre retiré
 *   recréé retrouverait sinon les droits de ses groupes). Les mêmes contrôles sont refaits à l'acceptation.
 *
 * Ordre des verrous : `guests` puis `team`, comme `UpdateHousehold`, `DeleteHousehold` et `CreateGroup`, jamais l'inverse
 * (m192 : sinon interblocage 40P01). Le jeton n'est rendu qu'une fois et n'est jamais journalisé (S1). Réservée à son
 * contrôleur par un test d'architecture.
 *
 * @throws AccessLinkRefused
 * @throws ModelNotFoundException personne inconnue ou d'un autre mariage (S5)
 * @throws InvalidArgumentException durée hors bornes
 */
final readonly class InviteCoOrganizer
{
    /** Verrou de l'écriture des foyers et des personnes (même nom que `CountRemainingGuestSlots::LOCK`). */
    public const string GUESTS_LOCK = 'guests';

    /** Les seuls préréglages qu'une invitation peut accorder (m270). */
    public const array ALLOWED_PRESETS = [MembershipPreset::CoOrganizer, MembershipPreset::CoOrganizerWithBudget];

    public function __construct(private PermissionResolver $resolver, private IssueAccessLink $issue, private SerializedPerWedding $serialized) {}

    public function __invoke(User $actor, MembershipPreset $preset, DateInterval $validFor, ?string $personId = null): IssuedAccessLink
    {
        if (! in_array($preset, self::ALLOWED_PRESETS, true)) {
            throw AccessLinkRefused::coupleOnly();
        }

        $invite = fn (): IssuedAccessLink => ($this->serialized)(GrantPermission::LOCK, fn (): IssuedAccessLink => $this->invite($actor, $preset, $validFor, $personId));

        return $personId === null ? $invite() : ($this->serialized)(self::GUESTS_LOCK, $invite);
    }

    private function invite(User $actor, MembershipPreset $preset, DateInterval $validFor, ?string $personId): IssuedAccessLink
    {
        $this->resolver->forget();
        $held = $this->resolver->for($actor);

        if (! $held->has(Permission::TeamManage)) {
            throw AccessLinkRefused::notAllowed();
        }

        if ($personId !== null) {
            $personId = Person::query()->findOrFail($personId)->id;

            if (Membership::query()->where('person_id', $personId)->exists()) {
                throw AccessLinkRefused::personUnavailable();
            }
        }

        foreach ($this->resolver->effective($preset, $personId)->all() as $permission) {
            if (! $held->has($permission)) {
                throw AccessLinkRefused::notHeld();
            }
        }

        return ($this->issue)($actor, $preset, $validFor, $personId);
    }
}
