<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Support\Tenancy\BelongsToWedding;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Un consentement recueilli (34a, S12) : une personne a accepté une version exacte d'un texte, à une date. Preuve :
 * jamais modifiée, effacée seulement avec la personne (déclencheurs de la migration). Aucun attribut assignable en
 * masse ; l'Action qui l'écrit vient avec la tâche 34b.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string $person_id
 * @property string $consent_text_id
 * @property CarbonInterface $given_at
 */
final class Consent extends Model
{
    use BelongsToWedding, HasUuids;

    public $timestamps = false;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['given_at' => 'datetime'];
    }
}
