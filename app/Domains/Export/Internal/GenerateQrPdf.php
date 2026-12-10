<?php

declare(strict_types=1);

namespace App\Domains\Export\Internal;

use App\Domains\Access\Public\Queries\ListActiveInvitationUrls;
use App\Domains\Core\Internal\Household;
use App\Domains\Export\Public\Data\QrPdfStatus;
use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\SerializedPerWedding;
use App\Support\Tenancy\WeddingFiles;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Job : produit le PDF des QR d'un mariage (tâche 29, S6, S16). Il ne porte que l'identifiant de la demande et le `wedding_id`
 * du mariage qui l'a expédiée : aucun lien ni jeton ne passe par la file (le job lit les liens actifs une fois le contexte posé
 * par le middleware ; un job sans mariage échoue). Un foyer sans lien actif n'a pas de carte : aucun lien n'est créé ici. Le PDF
 * est écrit sur le disque privé du mariage (`WeddingFiles`), expire 48 h plus tard, et rien n'est écrit dans un journal. Un
 * seul essai : refaire une demande vaut mieux qu'un second passage silencieux.
 */
final class GenerateQrPdf implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId, Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public readonly string $exportId)
    {
        $this->captureWedding();
    }

    public function handle(ListActiveInvitationUrls $links, QrPdfRenderer $renderer, WeddingFiles $files): void
    {
        $export = QrPdfExport::query()->find($this->exportId);

        if (! $export instanceof QrPdfExport || $export->status !== QrPdfStatus::Queued) {
            return;
        }

        $export->status = QrPdfStatus::Processing;
        $export->save();

        $urls = [];

        foreach ($links() as $link) {
            $urls[$link->householdId] = $link->url;
        }

        $cards = [];

        foreach (Household::query()->whereIn('id', array_keys($urls))->get() as $household) {
            $cards[] = ['label' => $household->name, 'url' => $urls[$household->id]];
        }

        usort($cards, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        $files->put($export->relativePath(), $renderer($cards, __('export.qr_pdf.caption')));

        $households = count($cards);
        $skipped = Household::query()->count() - $households;

        // Sérialisé avec les demandes : une demande jugée périmée entre-temps ne publie rien, et un seul PDF reste prêt.
        app(SerializedPerWedding::class)('qr-pdf', function () use ($export, $files, $households, $skipped): void {
            $current = QrPdfExport::query()->lockForUpdate()->find($export->id);

            if (! $current instanceof QrPdfExport || $current->status !== QrPdfStatus::Processing) {
                $files->delete($export->relativePath());

                return;
            }

            foreach (QrPdfExport::query()->where('status', QrPdfStatus::Ready->value)->whereKeyNot($export->id)->get() as $other) {
                $files->delete($other->relativePath());

                if (! $other->isExpired()) {
                    $other->expires_at = Date::now();
                    $other->save();
                }
            }

            $current->households = $households;
            $current->skipped = $skipped;
            $current->status = QrPdfStatus::Ready;
            $current->finished_at = Date::now();
            $current->expires_at = Date::now()->addHours(QrPdfExport::LIFETIME_HOURS);
            $current->save();
        });
    }

    /** Hors middleware : sans contexte de mariage, donc entouré de `inWeddingContext()`. */
    public function failed(Throwable $exception): void
    {
        $this->inWeddingContext(function (): void {
            $export = QrPdfExport::query()->find($this->exportId);

            if (! $export instanceof QrPdfExport) {
                return;
            }

            if ($export->status === QrPdfStatus::Queued || $export->status === QrPdfStatus::Processing) {
                // Un fichier déjà écrit ne survit pas à l'échec (m130, partie simple).
                app(WeddingFiles::class)->delete($export->relativePath());
                $export->status = QrPdfStatus::Failed;
                $export->finished_at = Date::now();
                $export->save();
            }
        });
    }
}
