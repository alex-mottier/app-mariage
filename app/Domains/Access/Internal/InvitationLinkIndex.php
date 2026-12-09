<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Support\Tenancy\RootQueryBuilder;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Index des liens d'invitation, **en lecture seule**, à travers les mariages (S2, S5) : un invité arrive sur le site avec
 * un jeton, avant qu'un mariage soit le contexte, et seule l'empreinte du jeton dit à quel foyer et à quel mariage il
 * appartient. Même table que `InvitationLink`, sans scope de mariage : la requête de base est une liste d'autorisations
 * (`RootQueryBuilder`) :
 *
 * - une lecture doit désigner **une empreinte** (`where token_hash = ?`) ; aucune lecture « tous les liens » ou « tous les
 *   liens d'un mariage » ;
 * - aucune écriture, aucune jointure, aucun SQL brut.
 *
 * Le jeton chiffré n'est jamais lu ici. Usage réservé à la Query `ResolveInvitationToken` (test d'archi).
 *
 * @property string $id
 * @property string $wedding_id
 * @property string $household_id
 * @property string $token_hash
 * @property Carbon|null $revoked_at
 */
#[Hidden(['token_hash'])]
final class InvitationLinkIndex extends Model
{
    protected $table = 'invitation_links';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }

    protected function newBaseQueryBuilder(): QueryBuilder
    {
        $connection = $this->getConnection();

        return new RootQueryBuilder(
            $connection,
            $connection->getQueryGrammar(),
            $connection->getPostProcessor(),
            static fn (QueryBuilder $query): bool => false,
            'invitation_links',
            ['token_hash'],
            [],
        );
    }
}
