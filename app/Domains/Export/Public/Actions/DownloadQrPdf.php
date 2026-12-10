<?php

declare(strict_types=1);

namespace App\Domains\Export\Public\Actions;

use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Export\Internal\QrPdfExport;
use App\Domains\Export\Public\Data\QrPdfStatus;
use App\Domains\Export\Public\Exceptions\QrPdfRefused;
use App\Models\User;
use App\Support\Database\Atomically;
use App\Support\Tenancy\WeddingFiles;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : lit le PDF des QR d'un mariage pour le télécharger (tâche 29, S16). L'appelant autorise (`wedding.export`) ; la
 * demande est cherchée dans le mariage du contexte (inconnue ou d'un autre mariage : `ModelNotFoundException`, 404, S5). Un PDF
 * qui a plus de 48 h est refusé et son fichier supprimé (`QrPdfRefused::expired`) ; un PDF pas prêt ou dont le fichier a disparu
 * est refusé (`notReady`). Chaque téléchargement servi est journalisé (l'export en sujet, `meta` vide), sauf quand `$audited` est faux (un `HEAD` n'envoie aucun octet : m132). Rend les octets du PDF :
 * ils ne vont que dans la réponse, jamais dans un journal.
 *
 * @throws ModelNotFoundException
 * @throws QrPdfRefused
 */
final readonly class DownloadQrPdf
{
    public function __construct(
        private Atomically $atomically,
        private RecordAuditEvent $audit,
        private WeddingFiles $files,
    ) {}

    public function __invoke(User $actor, string $exportId, bool $audited = true): string
    {
        $export = QrPdfExport::query()->findOrFail($exportId);

        if ($export->isExpired()) {
            $this->files->delete($export->relativePath());

            throw QrPdfRefused::expired();
        }

        if ($export->status !== QrPdfStatus::Ready || ! $this->files->exists($export->relativePath())) {
            throw QrPdfRefused::notReady();
        }

        $bytes = $this->files->get($export->relativePath()) ?? throw QrPdfRefused::notReady();

        if ($audited) {
            ($this->atomically)(fn () => ($this->audit)(AuditAction::QrPdfDownloaded, $actor, $export));
        }

        return $bytes;
    }
}
