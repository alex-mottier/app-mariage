<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Guests\Internal\GuestImport;
use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Domains\Guests\Public\Exceptions\GuestImportNotReady;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action : abandonne un import du mariage du contexte (supprime la ligne et, avec elle, le fichier reçu). Refusé tant que le
 * job travaille dessus. Un import inconnu ou d'un autre mariage lève `ModelNotFoundException` (404, S5).
 *
 * @throws ModelNotFoundException
 * @throws GuestImportNotReady
 */
final readonly class DiscardGuestImport
{
    public function __invoke(string $importId): void
    {
        $import = GuestImport::query()->findOrFail($importId);

        if ($import->status === GuestImportStatus::Queued || $import->status === GuestImportStatus::Processing) {
            throw GuestImportNotReady::notStaged();
        }

        $import->delete();
    }
}
