<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Actions;

use App\Domains\Access\Internal\Group;
use App\Domains\Access\Internal\PermissionResolver;
use App\Domains\Access\Public\Exceptions\GrantRefused;
use App\Domains\Access\Public\Exceptions\GroupRefused;
use App\Domains\Access\Public\Permission;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Models\User;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Action : crée un groupe, **sans aucun grant**, dans le mariage du contexte (S5 : `wedding_id` vient du contexte). Réservée
 * à `guests.edit`, vérifiée ici (défense en profondeur, m34) ; le refus est journalisé (`GroupMemberRefused`, règle
 * `not_allowed`, sans le nom demandé). Un groupe créé à la volée ne porte jamais de droits : seules les Actions d'octroi
 * (`GrantPermission`) en posent, avec leurs règles. Le nom est nettoyé (espaces) et unique dans le mariage sans tenir compte
 * de la casse ; le nombre de groupes est borné (`guests.max_groups`). Le contrôle et l'écriture sont sérialisés par mariage
 * et l'index unique `(wedding_id, lower(name))` fait foi si deux requêtes passent ensemble (m65). Le verrou d'équipe (`team`) est pris avant celui des groupes : l'ordre est toujours `guests > team > groups`. Renvoie l'identifiant du groupe.
 *
 * @throws GrantRefused
 * @throws GroupRefused
 */
final readonly class CreateGroup
{
    public function __construct(private PermissionResolver $resolver, private SerializedPerWedding $serialized, private RecordAuditEvent $audit) {}

    public function __invoke(User $actor, string $name): string
    {
        if (! $this->resolver->for($actor)->has(Permission::GuestsEdit)) {
            ($this->audit)(AuditAction::GroupMemberRefused, $actor, meta: ['rule' => 'not_allowed']);

            throw GrantRefused::notAllowed();
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '' || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('A group name has 1 to 80 characters.');
        }

        try {
            // Ordre unique des verrous : guests > team > groups. `team` d'abord (réentrant), comme les écritures de groupe.
            return ($this->serialized)(GrantPermission::LOCK, fn (): string => ($this->serialized)('groups', function () use ($name): string {
                $existing = Group::query()->get(['name'])->map(fn (Group $group): string => mb_strtolower($group->name))->all();
                $max = config()->integer('guests.max_groups', 50);

                if (count($existing) >= $max) {
                    throw GroupRefused::limitReached($max);
                }

                if (in_array(mb_strtolower($name), $existing, true)) {
                    throw GroupRefused::nameTaken();
                }

                $group = new Group;
                $group->fill(['name' => $name]);
                $group->save();

                return $group->id;
            }));
        } catch (UniqueConstraintViolationException) {
            throw GroupRefused::nameTaken();
        }
    }
}
