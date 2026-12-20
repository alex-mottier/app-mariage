<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\MembershipPreset;
use App\Models\User;
use DateInterval;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * Écriture commune des deux émissions (mariage, console), dans le mariage du contexte (S5). Le jeton en clair est haché
 * avant l'écriture (l'appelant le génère et le garde, ici il n'entre que pour son empreinte). La durée de validité est bornée : un lien d'accès est
 * court (S1, S11).
 */
final class AccessLinkWriter
{
    public const int MAX_VALIDITY_DAYS = 30;

    public function create(User $actor, MembershipPreset $preset, DateInterval $validFor, string $token, ?string $personId = null): AccountInvitation
    {
        $now = Date::now();
        $expiresAt = $now->copy()->add($validFor);

        if ($expiresAt <= $now || $expiresAt > $now->copy()->addDays(self::MAX_VALIDITY_DAYS)) {
            throw new InvalidArgumentException('An access link is valid for more than zero and at most '.self::MAX_VALIDITY_DAYS.' days.');
        }

        $invitation = new AccountInvitation;
        $invitation->forceFill([
            'token_hash' => InvitationToken::hash($token),
            'preset' => $preset,
            'expires_at' => $expiresAt,
            'created_by' => $actor->id,
            'person_id' => $personId,
        ]);
        $invitation->save();

        return $invitation;
    }

    /**
     * Annule les liens encore utilisables d'un préréglage dans le mariage du contexte (m317) : ils sont marqués consommés (`consumed_at`,
     * sans `consumed_by`), donc refusés à l'acceptation comme n'importe quel lien usé. Chaque annulation est une écriture
     * conditionnelle (`consumed_at IS NULL`) : un lien accepté entre-temps n'est pas touché. Rend les liens réellement annulés.
     *
     * @return list<AccountInvitation>
     */
    public function revokePending(MembershipPreset $preset): array
    {
        $now = Date::now();
        $revoked = [];

        $pending = AccountInvitation::query()->where('preset', $preset)->whereNull('consumed_at')->where('expires_at', '>', $now)->get();

        foreach ($pending as $invitation) {
            $won = AccountInvitation::query()->whereKey($invitation->id)->whereNull('consumed_at')->update(['consumed_at' => $now, 'updated_at' => $now]);

            if ($won === 1) {
                $revoked[] = $invitation;
            }
        }

        return $revoked;
    }
}
