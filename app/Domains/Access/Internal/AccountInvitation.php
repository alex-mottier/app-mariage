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
        ];
    }
}
