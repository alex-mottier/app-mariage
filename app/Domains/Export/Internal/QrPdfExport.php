<?php

declare(strict_types=1);

namespace App\Domains\Export\Internal;

use App\Domains\Export\Public\Data\QrPdfStatus;
use App\Support\Tenancy\BelongsToWedding;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Demande de PDF des QR d'un mariage (tâche 29, S5, S16). Table de mariage ordinaire : trait, `wedding_id` du contexte, aucun
 * attribut assignable en masse (seules les Actions et le job l'écrivent). Le modèle ne porte jamais un lien ni un jeton : le
 * fichier est sur le disque privé, chemin `exports/qr-pdf-{id}.pdf` sous `weddings/{wedding_id}/`.
 *
 * @property string $id UUIDv7
 * @property string $wedding_id
 * @property string|null $requested_by
 * @property QrPdfStatus $status jamais `Expired` en base
 * @property int $households
 * @property int $skipped
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class QrPdfExport extends Model
{
    use BelongsToWedding, HasUuids;

    /** Durée de vie d'un PDF généré, en heures (S16 : 24 à 48 h). */
    public const int LIFETIME_HOURS = 48;

    protected $table = 'qr_pdf_exports';

    /** Chemin du fichier sous le dossier du mariage (`WeddingFiles`). */
    public function relativePath(): string
    {
        return 'exports/qr-pdf-'.$this->id.'.pdf';
    }

    public function isExpired(): bool
    {
        return $this->status === QrPdfStatus::Ready && $this->expires_at !== null && ! $this->expires_at->isFuture();
    }

    /** L'état vu de l'extérieur : un PDF prêt mais périmé est `Expired`. */
    public function visibleStatus(): QrPdfStatus
    {
        return $this->isExpired() ? QrPdfStatus::Expired : $this->status;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => QrPdfStatus::class,
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
