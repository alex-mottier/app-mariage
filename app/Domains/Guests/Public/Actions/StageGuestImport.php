<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Guests\Internal\ColumnGuesser;
use App\Domains\Guests\Internal\GuestImport;
use App\Domains\Guests\Internal\GuestImportSettings;
use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Models\User;
use App\Support\Database\Atomically;
use App\Support\Spreadsheet\SpreadsheetFormat;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\UnreadableSpreadsheet;

/**
 * Action : reçoit le contenu d'un tableur (fichier ou texte collé) et prépare l'import dans le mariage du contexte (S5). Le
 * fichier est contrôlé **avant** tout (taille, lignes, colonnes, bombe zip, XXE : `SpreadsheetReader`, S15) ; un fichier refusé
 * lève `UnreadableSpreadsheet` et rien n'est gardé. Sinon l'import est mis de côté (`staged`) avec l'aperçu des premières lignes
 * et la correspondance de colonnes proposée d'après les en-têtes. Un seul import en attente par compte, et ceux de plus d'un jour
 * sont purgés : un fichier abandonné ne reste pas (c'est un fichier de personnes). Renvoie l'identifiant de l'import.
 *
 * @throws UnreadableSpreadsheet
 */
final readonly class StageGuestImport
{
    public function __construct(
        private Atomically $atomically,
        private SpreadsheetReader $reader,
        private GuestImportSettings $settings,
        private ColumnGuesser $guesser,
    ) {}

    public function __invoke(User $actor, string $content): string
    {
        $data = ($this->reader)($content, $this->settings->limits());
        $width = $data->columnCount();
        $headers = $this->padded($data->rows[0], $width);

        return ($this->atomically)(function () use ($actor, $content, $data, $width, $headers): string {
            $staged = GuestImportStatus::Staged->value;
            GuestImport::query()->where('status', $staged)->where('created_by', $actor->id)->delete();
            GuestImport::query()->where('status', $staged)->where('created_at', '<', now()->subDay())->delete();

            $import = new GuestImport;
            $import->created_by = (string) $actor->id;
            $import->status = GuestImportStatus::Staged;
            $import->format = $data->format === SpreadsheetFormat::Xlsx ? 'xlsx' : 'csv';
            $import->payload = base64_encode($content);
            $import->headers = $headers;
            $import->preview = array_map(fn (array $row): array => $this->padded($row, $width), array_slice($data->rows, 1, $this->settings->previewRows()));
            $import->row_count = count($data->rows);
            $import->has_header = true;
            $import->mapping = ($this->guesser)($headers)->toColumns();
            $import->save();

            return $import->id;
        });
    }

    /**
     * @param  list<string>  $row
     * @return list<string>
     */
    private function padded(array $row, int $width): array
    {
        return array_pad($row, $width, '');
    }
}
