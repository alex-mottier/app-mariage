<?php

declare(strict_types=1);

namespace App\Domains\Export\Public\Actions;

use App\Domains\Access\Public\Queries\CountActiveInvitationLinks;
use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Export\Internal\GenerateQrPdf;
use App\Domains\Export\Internal\QrPdfExport;
use App\Domains\Export\Public\Data\QrPdfData;
use App\Domains\Export\Public\Data\QrPdfStatus;
use App\Domains\Export\Public\Exceptions\QrPdfRefused;
use App\Models\User;
use App\Support\Database\Atomically;
use App\Support\Tenancy\WeddingFiles;
use Illuminate\Support\Facades\Date;

/**
 * Action : demande le PDF des QR du mariage du contexte (tâche 29, S16). Crée la demande, journalise (l'export en sujet, le
 * nombre de foyers en `meta`, jamais un lien) et expédie le job. L'appelant autorise (`wedding.export`). Refuse, sans rien
 * créer, un mariage où aucun foyer n'a de lien actif : l'Action ne crée jamais de lien. Une demande déjà en cours (moins de
 * 10 minutes) est rendue telle quelle : un double clic n'expédie pas deux jobs. Une nouvelle demande retire les PDF
 * précédents (fichier supprimé, ils expirent) : un seul PDF porteur de liens existe à la fois.
 *
 * @throws QrPdfRefused
 */
final readonly class RequestQrPdf
{
    /** Au-delà, une demande restée en file est considérée perdue et peut être refaite. */
    private const int STALE_AFTER_MINUTES = 10;

    public function __construct(
        private Atomically $atomically,
        private CountActiveInvitationLinks $activeLinks,
        private RecordAuditEvent $audit,
        private WeddingFiles $files,
    ) {}

    public function __invoke(User $actor): QrPdfData
    {
        $dispatch = false;

        $export = ($this->atomically)(function () use ($actor, &$dispatch): QrPdfExport {
            $pending = QrPdfExport::query()
                ->whereIn('status', [QrPdfStatus::Queued->value, QrPdfStatus::Processing->value])
                ->where('created_at', '>', Date::now()->subMinutes(self::STALE_AFTER_MINUTES))
                ->latest('created_at')
                ->first();

            if ($pending instanceof QrPdfExport) {
                return $pending;
            }

            $households = ($this->activeLinks)();

            if ($households === 0) {
                throw QrPdfRefused::noLinks();
            }

            $this->retirePrevious();

            $export = new QrPdfExport;
            $export->forceFill(['requested_by' => (string) $actor->getKey(), 'status' => QrPdfStatus::Queued, 'households' => 0, 'skipped' => 0]);
            $export->save();

            ($this->audit)(AuditAction::QrPdfRequested, $actor, $export, ['households' => $households]);
            $dispatch = true;

            return $export;
        });

        // Après la transaction : le job doit retrouver la demande validée.
        if ($dispatch) {
            GenerateQrPdf::dispatch($export->id);
        }

        return new QrPdfData($export->id, $export->visibleStatus(), $export->households, $export->skipped, $export->expires_at?->toIso8601String());
    }

    /** Supprime les fichiers des PDF précédents encore prêts et les marque périmés. */
    private function retirePrevious(): void
    {
        foreach (QrPdfExport::query()->where('status', QrPdfStatus::Ready->value)->get() as $previous) {
            $this->files->delete($previous->relativePath());

            if ($previous->expires_at === null || $previous->expires_at->isFuture()) {
                $previous->expires_at = Date::now();
                $previous->save();
            }
        }
    }
}
