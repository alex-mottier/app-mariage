<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Guests\Internal\ColumnGuesser;
use App\Domains\Guests\Internal\GuestImport;
use App\Domains\Guests\Internal\GuestImportSettings;
use App\Domains\Guests\Public\Data\ColumnMapping;
use App\Domains\Guests\Public\Data\GuestImportData;
use App\Domains\Guests\Public\Data\GuestImportPageData;
use App\Domains\Guests\Public\Data\GuestImportProblemData;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Query : ce que la page d'import affiche (S5 : mariage du contexte, fail-closed ; S8 : DTO, jamais un modèle). Sans
 * identifiant, seulement les limites et la place restante ; avec un identifiant, l'import en cours. Un identifiant inconnu ou
 * d'un autre mariage lève `ModelNotFoundException` (404). Le fichier reçu (`payload`) n'est jamais lu ici.
 *
 * @throws ModelNotFoundException
 */
final readonly class ShowGuestImportPage
{
    public function __construct(
        private GuestImportSettings $settings,
        private CountRemainingGuestSlots $remaining,
        private ColumnGuesser $guesser,
    ) {}

    public function __invoke(?string $importId): GuestImportPageData
    {
        $limits = $this->settings->limits();
        $import = $importId === null ? null : GuestImport::query()->findOrFail($importId);

        return new GuestImportPageData($limits->maxBytes, $limits->maxRows - 1, ($this->remaining)(), $import === null ? null : $this->dataOf($import));
    }

    private function dataOf(GuestImport $import): GuestImportData
    {
        $headers = $import->headers ?? [];

        return new GuestImportData(
            $import->id,
            $import->status,
            $import->row_count,
            $import->has_header,
            $headers,
            $import->preview ?? [],
            $import->mapping === null ? ($this->guesser)($headers) : ColumnMapping::fromColumns($import->mapping),
            $import->households_created,
            $import->people_created,
            $import->rows_skipped,
            array_map(fn (array $problem): GuestImportProblemData => new GuestImportProblemData($problem['row'], $problem['reason']), $import->problems ?? []),
            $import->failure_reason,
        );
    }
}
