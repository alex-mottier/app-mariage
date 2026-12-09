<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Actions\CreateHousehold;
use App\Domains\Guests\Public\Data\ColumnMapping;
use App\Domains\Guests\Public\Data\GuestImportStatus;
use App\Domains\Guests\Public\Exceptions\GuestLimitReached;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\UnreadableSpreadsheet;
use App\Support\Tenancy\SerializedPerWedding;
use Throwable;

/**
 * Exécute un import d'invités dans le mariage du contexte (appelé par le job `ProcessGuestImport`, qui pose ce contexte).
 *
 * 1. Prend l'import (`queued` → `processing`, en une seule requête : un second job pour le même import ne fait rien).
 * 2. Relit le fichier avec les mêmes limites qu'à l'envoi (S15) et analyse les lignes, **hors verrou**.
 * 3. Sous le verrou du mariage (m60, `SerializedPerWedding`) : vérifie que le plafond de personnes (m58) laisse la place à
 *    **toutes** les personnes, puis crée les foyers. Tout ou rien : un plafond dépassé n'écrit rien, une exception défait tout.
 * 4. Efface le fichier reçu et l'aperçu (données de personnes), garde les compteurs et les numéros de ligne écartés.
 *
 * Jamais d'exception vers le job : un échec est noté sur l'import (`failure_reason`, un code), sans réessai qui doublerait
 * des écritures ; l'exception inattendue n'est journalisée que par son type (ses messages SQL peuvent citer des valeurs).
 */
final readonly class GuestImportRunner
{
    public function __construct(
        private SpreadsheetReader $reader,
        private ImportRowParser $parser,
        private GuestImportSettings $settings,
        private SerializedPerWedding $serialized,
        private CountRemainingGuestSlots $remaining,
        private CreateHousehold $createHousehold,
    ) {}

    public function __invoke(string $importId): void
    {
        $claimed = GuestImport::query()
            ->whereKey($importId)
            ->where('status', GuestImportStatus::Queued->value)
            ->update(['status' => GuestImportStatus::Processing->value]);

        if ($claimed !== 1) {
            return;
        }

        $import = GuestImport::query()->findOrFail($importId);

        try {
            $parsed = $this->parse($import);
            $this->write($parsed);
            $this->finish($import, GuestImportStatus::Done, $parsed, null);
        } catch (GuestLimitReached) {
            $this->finish($import, GuestImportStatus::Failed, null, 'limit_reached');
        } catch (UnreadableSpreadsheet $refused) {
            $this->finish($import, GuestImportStatus::Failed, null, $refused->reason);
        } catch (Throwable $failure) {
            logger()->error('A guest import failed.', ['exception' => $failure::class, 'import' => $importId]);
            $this->finish($import, GuestImportStatus::Failed, null, 'unexpected');
        }
    }

    private function parse(GuestImport $import): ParsedImport
    {
        $content = base64_decode((string) $import->payload, true);

        if ($content === false) {
            throw UnreadableSpreadsheet::because(UnreadableSpreadsheet::UNREADABLE);
        }

        $data = ($this->reader)($content, $this->settings->limits());

        return ($this->parser)(
            $data->rows,
            ColumnMapping::fromColumns($import->mapping ?? []),
            $import->has_header,
            config()->integer('guests.max_household_members'),
        );
    }

    private function write(ParsedImport $parsed): void
    {
        ($this->serialized)(CountRemainingGuestSlots::LOCK, function () use ($parsed): void {
            if ($parsed->peopleCount() > ($this->remaining)()) {
                throw GuestLimitReached::for(CountRemainingGuestSlots::maxPeople());
            }

            foreach ($parsed->households as $household) {
                ($this->createHousehold)($household);
            }
        });
    }

    private function finish(GuestImport $import, GuestImportStatus $status, ?ParsedImport $parsed, ?string $failure): void
    {
        $import->status = $status;
        $import->failure_reason = $failure;
        $import->payload = null;
        $import->headers = null;
        $import->preview = null;
        $import->finished_at = now();

        if ($parsed !== null) {
            $import->households_created = count($parsed->households);
            $import->people_created = $parsed->peopleCount();
            $import->rows_skipped = count($parsed->problems);
            $import->problems = array_slice($parsed->problems, 0, $this->settings->maxProblems());
        }

        $import->save();
    }
}
