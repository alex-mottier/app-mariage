<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Support\Tenancy\CarriesWeddingId;
use App\Support\Tenancy\WeddingJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Job : traite un import d'invités (tâche 25). Il ne porte que l'identifiant de l'import et le `wedding_id` du mariage qui l'a
 * expédié (S6) : le middleware de contexte pose ce mariage avant `handle()` ; un job sans mariage échoue. Un seul essai (le
 * runner prend l'import avant d'écrire, un second passage ne ferait rien) ; la durée maximale reste sous le `retry_after` de
 * la file `database`, pour qu'il ne soit pas redistribué en cours de route. Si le processus est tué avant que le runner ait
 * effacé le fichier (délai dépassé, mémoire, redéploiement), `failed()` passe l'import en `failed` (`unexpected`) et vide le
 * fichier, les en-têtes et l'aperçu (S12) : des données de personnes ne restent pas sur un import que personne ne peut finir.
 */
final class ProcessGuestImport implements ShouldQueue, WeddingJob
{
    use CarriesWeddingId, Dispatchable, Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public readonly string $importId)
    {
        $this->captureWedding();
    }

    public function handle(GuestImportRunner $runner): void
    {
        $runner($this->importId);
    }

    /** Hors middleware : sans contexte de mariage, donc entouré de `inWeddingContext()`. */
    public function failed(Throwable $exception): void
    {
        $this->inWeddingContext(function (): void {
            GuestImport::query()
                ->whereKey($this->importId)
                ->whereIn('status', [GuestImportStatus::Queued->value, GuestImportStatus::Processing->value])
                ->update([
                    'status' => GuestImportStatus::Failed->value,
                    'failure_reason' => 'unexpected',
                    'payload' => null,
                    'headers' => null,
                    'preview' => null,
                    'finished_at' => now(),
                ]);
        });
    }
}
