<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Data\AccessKind;
use App\Support\Tenancy\BelongsToWedding;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Entrée du journal des accès d'un foyer (tâche 28b, S1, S5). Table de mariage ordinaire : trait, `wedding_id` du contexte.
 * En ajout seul (pas de `updated_at`), aucun attribut assignable en masse. Ne porte jamais le jeton, son empreinte, une
 * adresse IP ni un `User-Agent` brut.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $household_id
 * @property AccessKind $kind
 * @property string|null $agent nom de l'agent d'aperçu reconnu (`whatsapp`, `slack`…)
 * @property Carbon|null $created_at
 */
class AccessLog extends Model
{
    use BelongsToWedding, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'access_logs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => AccessKind::class];
    }
}
