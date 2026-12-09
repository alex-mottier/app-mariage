<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Core\Internal\Household;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;

/**
 * Écritures communes des Actions de lien d'invitation, dans le mariage du contexte (S5) : chercher le foyer, créer un lien
 * actif, révoquer le lien actif. Le jeton en clair ne sort jamais d'ici : il est haché et chiffré avant l'écriture.
 */
final class InvitationLinkIssuer
{
    /**
     * @throws ModelNotFoundException foyer inconnu ou d'un autre mariage
     */
    public function household(string $householdId): Household
    {
        return Household::query()->findOrFail($householdId);
    }

    public function activeLink(Household $household): ?InvitationLink
    {
        return InvitationLink::query()->where('household_id', $household->id)->whereNull('revoked_at')->first();
    }

    public function create(Household $household): InvitationLink
    {
        $token = InvitationToken::generate();

        $link = new InvitationLink;
        $link->forceFill([
            'household_id' => $household->id,
            'token_hash' => InvitationToken::hash($token),
            'token_encrypted' => $token,
        ]);
        $link->save();

        return $link;
    }

    /** Révoque le lien actif du foyer ; faux s'il n'y en avait pas. */
    public function revoke(Household $household): bool
    {
        $link = $this->activeLink($household);

        if (! $link instanceof InvitationLink) {
            return false;
        }

        $link->forceFill(['revoked_at' => Date::now()])->save();

        return true;
    }
}
