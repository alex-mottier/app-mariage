<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Guests\Internal\GuestImport;
use App\Domains\Guests\Internal\ProcessGuestImport;
use App\Domains\Guests\Public\Data\ColumnMapping;
use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Domains\Guests\Public\Exceptions\GuestImportNotReady;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : valide la correspondance de colonnes d'un import mis de côté et expédie le job qui l'exécute (tâche 25, S5). Un
 * identifiant inconnu ou d'un autre mariage lève `ModelNotFoundException` (404). Refuse, sans rien lancer, un import déjà
 * lancé ou terminé, une correspondance qui ne convient pas au fichier (prénom obligatoire, colonnes existantes, une colonne
 * par champ) et un fichier qui dépasserait déjà le plafond de personnes (m58) : le job refait ce dernier contrôle, sous le
 * verrou du mariage (m60), car le solde peut avoir changé entre-temps.
 *
 * @throws ModelNotFoundException
 * @throws GuestImportNotReady
 * @throws GuestLimitReached
 */
final readonly class StartGuestImport
{
    public function __construct(private Atomically $atomically, private CountRemainingGuestSlots $remaining) {}

    public function __invoke(string $importId, ColumnMapping $mapping, bool $hasHeader): void
    {
        ($this->atomically)(function () use ($importId, $mapping, $hasHeader): void {
            $import = GuestImport::query()->findOrFail($importId);

            if ($import->status !== GuestImportStatus::Staged) {
                throw GuestImportNotReady::notStaged();
            }

            $this->assertFits($mapping, count($import->headers ?? []));

            if ($import->row_count - ($hasHeader ? 1 : 0) > ($this->remaining)()) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            $import->mapping = $mapping->toColumns();
            $import->has_header = $hasHeader;
            $import->status = GuestImportStatus::Queued;
            $import->save();
        });

        // Expédié après la transaction : le job doit retrouver l'import validé.
        ProcessGuestImport::dispatch($importId);
    }

    private function assertFits(ColumnMapping $mapping, int $columns): void
    {
        $used = array_filter($mapping->toColumns(), static fn (?int $column): bool => $column !== null);

        if ($mapping->firstName === null
            || count($used) !== count(array_unique($used))
            || array_filter($used, static fn (int $column): bool => $column < 0 || $column >= $columns) !== []) {
            throw GuestImportNotReady::invalidMapping();
        }
    }
}
