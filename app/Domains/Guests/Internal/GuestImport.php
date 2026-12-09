<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Support\Tenancy\BelongsToWedding;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Import d'invités d'un mariage (tâche 25, S5). Table de mariage ordinaire : trait, `wedding_id` du contexte. Aucun attribut
 * n'est assignable en masse : seules les Actions et le job du domaine l'écrivent, attribut par attribut. `payload` (le fichier
 * reçu, en base 64), `headers` et `preview` sont des données de personnes : effacés à la fin du traitement.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string|null $created_by
 * @property GuestImportStatus $status
 * @property string $format
 * @property string|null $payload
 * @property list<string>|null $headers
 * @property list<list<string>>|null $preview
 * @property int $row_count
 * @property bool $has_header
 * @property array<string, int|null>|null $mapping
 * @property int $households_created
 * @property int $people_created
 * @property int $rows_skipped
 * @property list<array{row: int, reason: string}>|null $problems
 * @property string|null $failure_reason
 * @property CarbonInterface|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GuestImport extends Model
{
    use BelongsToWedding, HasUuids;

    protected $table = 'guest_imports';

    /**
     * Le fichier ne sort jamais d'une sérialisation du modèle (journal, réponse) : il n'est lu que par le job.
     *
     * @var list<string>
     */
    protected $hidden = ['payload'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => GuestImportStatus::class,
            'headers' => 'array',
            'preview' => 'array',
            'mapping' => 'array',
            'problems' => 'array',
            'has_header' => 'boolean',
            'finished_at' => 'datetime',
        ];
    }
}
