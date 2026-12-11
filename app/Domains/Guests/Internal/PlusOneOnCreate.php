<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Actions\SetPlusOneAllowance;
use App\Domains\Guests\Public\Exceptions\GuestsEditRefused;
use App\Models\User;

/**
 * Accord d'un +1 aux personnes qu'une Action vient de créer (32c1), dans la transaction de cette Action, sur le modèle de
 * `GroupsOnCreate` : tout passe par l'Action publique `SetPlusOneAllowance` et ses contrôles (`guests.edit`, journal). Un
 * refus annule la création entière.
 */
final readonly class PlusOneOnCreate
{
    public function __construct(private SetPlusOneAllowance $allow) {}

    /**
     * @param  list<string>  $personIds  personnes créées à qui accorder un +1
     *
     * @throws GuestsEditRefused
     */
    public function __invoke(User $actor, array $personIds): void
    {
        foreach ($personIds as $personId) {
            ($this->allow)($actor, $personId, true);
        }
    }
}
