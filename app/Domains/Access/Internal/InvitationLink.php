<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lien d'invitation d'un foyer (S2, S5). Table de mariage ordinaire. Le jeton n'existe jamais en clair ici : `token_hash`
 * (recherche) et `token_encrypted` (réaffichage, chiffré, jamais sérialisé). Aucun attribut assignable en masse : tout est
 * posé par `IssueInvitationLink` et `RegenerateInvitationLink`.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $household_id
 * @property string $token_hash
 * @property string $token_encrypted
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Hidden(['token_hash', 'token_encrypted'])]
final class InvitationLink extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'invitation_links';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'revoked_at' => 'datetime',
        ];
    }
}
