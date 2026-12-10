<?php

declare(strict_types=1);

namespace App\Domains\Export\Internal;

use App\Domains\Access\Public\Queries\ListActiveInvitationUrls;
use App\Domains\Core\Internal\Household;
use App\Domains\Export\Public\Data\QrPdfStatus;
use App\Support\Tenancy\CarriesWeddingId;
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

        $names = Household::query()->whereIn('id', array_keys($urls))->pluck('name', 'id');
        $cards = [];

        foreach ($names as $householdId => $name) {
            $cards[] = ['label' => (string) $name, 'url' => $urls[$householdId]];
        }

        usort($cards, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        $files->put($export->relativePath(), $renderer($cards, __('export.qr_pdf.caption')));

        $export->households = count($cards);
        $export->skipped = Household::query()->count() - count($cards);
        $export->status = QrPdfStatus::Ready;
        $export->finished_at = Date::now();
        $export->expires_at = Date::now()->addHours(QrPdfExport::LIFETIME_HOURS);
        $export->save();
    }

    /** Hors middleware : sans contexte de mariage, donc entouré de `inWeddingContext()`. */
    public function failed(Throwable $exception): void
    {
        $this->inWeddingContext(function (): void {
            QrPdfExport::query()
                ->whereKey($this->exportId)
                ->whereIn('status', [QrPdfStatus::Queued->value, QrPdfStatus::Processing->value])
                ->update(['status' => QrPdfStatus::Failed->value, 'finished_at' => Date::now()]);
        });
    }
}
