<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Second facteur de la console plateforme (tâche 23a1, S11, m251) : un secret TOTP par membre de l'équipe, séparé des
 * colonnes Fortify `users.two_factor_*` du back-office. Seuls les contrôleurs et l'action de la console l'utilisent
 * (`tests/Arch/AdminTotpTest.php`). Rien n'est assignable en masse : l'activation passe par `AdminTotp`.
 *
 * @property string $id UUIDv7
 * @property string $user_id
 * @property string $secret Chiffré (clé de l'application)
 * @property Carbon|null $confirmed_at
 */
final class AdminTotpCredential extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
