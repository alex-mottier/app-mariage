<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\MembershipPreset;
use App\Support\Tenancy\WeddingRootQueryBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Index des appartenances **d'un compte**, en lecture seule, à travers les mariages (S5, S9) : c'est la seule façon de
 * savoir à quels mariages un compte a accès (ability `access-wedding`, sélecteur de mariage) avant qu'un mariage soit
 * le contexte. Même table que `Membership`, mais sans scope de mariage : la requête de base est une liste
 * d'autorisations (`WeddingRootQueryBuilder`) :
 *
 * - une lecture doit désigner **un compte** (`where user_id = ?`), au plus complétée de conditions simples ;
 * - aucune écriture, aucune jointure, aucun SQL brut, aucune lecture « tous les comptes » ou « tous les membres d'un
 *   mariage ».
 *
 * Les écritures passent par `Membership`, dans le contexte du mariage. Son usage est réservé à `app/Domains/Access`
 * (frontière de domaine) et listé dans `tests/Arch/TenantBypassTest.php`.
 *
 * @property string $id
 * @property string $wedding_id
 * @property string $user_id
 * @property MembershipPreset $preset
 * @property Carbon|null $pinned_at
 * @property Carbon|null $last_opened_at
 */
final class MembershipIndex extends Model
{
    protected $table = 'memberships';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preset' => MembershipPreset::class,
            'pinned_at' => 'datetime:Y-m-d H:i:s.u',
            'last_opened_at' => 'datetime:Y-m-d H:i:s.u',
        ];
    }

    protected function newBaseQueryBuilder(): QueryBuilder
    {
        $connection = $this->getConnection();

        return new WeddingRootQueryBuilder(
            $connection,
            $connection->getQueryGrammar(),
            $connection->getPostProcessor(),
            static fn (QueryBuilder $query): bool => false,
            'memberships',
            ['user_id'],
            [],
        );
    }
}
