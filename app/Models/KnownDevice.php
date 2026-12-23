<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Appareil déjà vu d'un compte (tâche 23c1, S19). Table de la plateforme, sans mariage : un compte n'appartient à aucun
 * mariage. Seul `App\Auth\KnownDevices` l'écrit ; le jeton du cookie n'y est jamais gardé en clair.
 *
 * @property string $id UUIDv7
 * @property string $user_id
 * @property string $token_hash SHA-256 du jeton du cookie
 * @property Carbon $last_seen_at
 */
final class KnownDevice extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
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
