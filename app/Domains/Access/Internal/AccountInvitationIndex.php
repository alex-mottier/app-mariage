<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Support\Tenancy\RootQueryBuilder;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Index des liens d'accès, **en lecture seule**, à travers les mariages (S1, S5) : le compte qui ouvre un lien n'est pas
 * encore membre, aucun mariage n'est le contexte, et seule l'empreinte du jeton dit à quel mariage il mène. Même table
 * que `AccountInvitation`, sans scope de mariage : la requête de base est une liste d'autorisations (`RootQueryBuilder`) :
 * une lecture doit désigner **une empreinte** (`where token_hash = ?`), aucune écriture, aucune jointure, aucun SQL brut.
 * Seules `id` et `wedding_id` sont lues (la consommation se fait ensuite dans le contexte du mariage). Usage réservé à
 * l'Action `AcceptAccessLink` (test d'archi).
 *
 * @property string $id
 * @property string $wedding_id
 * @property string $token_hash
 */
#[Hidden(['token_hash'])]
final class AccountInvitationIndex extends Model
{
    protected $table = 'account_invitations';

    protected $keyType = 'string';

    public $incrementing = false;

    public const array COLUMNS = ['id', 'wedding_id', 'token_hash'];

    protected static function booted(): void
    {
        self::addGlobalScope('columns', static fn (Builder $query): Builder => $query->select(self::COLUMNS));
    }

    protected function newBaseQueryBuilder(): QueryBuilder
    {
        $connection = $this->getConnection();

        return new RootQueryBuilder(
            $connection,
            $connection->getQueryGrammar(),
            $connection->getPostProcessor(),
            static fn (QueryBuilder $query): bool => false,
            'account_invitations',
            ['token_hash'],
            [],
        );
    }
}
