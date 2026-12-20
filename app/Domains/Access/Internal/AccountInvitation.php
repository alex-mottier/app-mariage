<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\MembershipPreset;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lien d'accès à usage unique (S1, S11). Table de mariage ordinaire. Le jeton n'existe jamais ici : seule son empreinte
 * (`token_hash`, cachée) est stockée. Aucun attribut assignable en masse : tout est posé par `IssueAccessLink`,
 * `IssueAccessLinkAsPlatformAdmin` et `AcceptAccessLink`.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $token_hash
 * @property MembershipPreset $preset
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property string|null $consumed_by
 * @property Carbon|null $revoked_at
 * @property Carbon|null $expiry_recorded_at
 * @property string|null $person_id personne (avec foyer) que le compte rejoindra, ou null
 * @property string $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Hidden(['token_hash'])]
final class AccountInvitation extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'account_invitations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preset' => MembershipPreset::class,
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'expiry_recorded_at' => 'datetime',
        ];
    }

    /**
     * L'état du lien, lu dans ses propres colonnes (m328) : `revoked_at` d'abord, puis `consumed_at` ; jamais `consumed_by`,
     * qui redevient nul quand le compte accepté est effacé.
     */
    public function state(): AccountInvitationState
    {
        return match (true) {
            $this->revoked_at !== null => AccountInvitationState::Revoked,
            $this->consumed_at !== null => AccountInvitationState::Accepted,
            $this->expires_at->isPast() => AccountInvitationState::Expired,
            default => AccountInvitationState::Pending,
        };
    }
}
