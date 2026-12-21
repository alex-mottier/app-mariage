<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Compliance\Public\Actions\RecordAuditEvent;
use App\Domains\Compliance\Public\Actions\RecordConsent;
use App\Domains\Compliance\Public\Actions\RequirePublishedHealthConsentTexts;
use App\Domains\Compliance\Public\AuditAction;
use App\Domains\Compliance\Public\Exceptions\ConsentTextStale;
use App\Domains\Compliance\Public\Exceptions\ConsentTextUnpublished;
use App\Domains\Core\Internal\Person;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Domains\Guests\Public\Exceptions\PersonHealthRefused;
use App\Models\User;
use App\Support\Database\Atomically;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Action (34b1, S12) : enregistre, corrige ou efface les allergies d'une personne du mariage du contexte.
 *
 * - **Enregistrer ou corriger** (valeur non vide) : exige le consentement explicite à `true` et la version du texte
 *   `health_allergies` que l'écran affichait ; pour la saisie d'un autre membre du foyer, aussi `health_on_behalf` (donné par
 *   la personne qui saisit). Sans consentement, rien n'est écrit. Chaque version transmise est revalidée contre la version
 *   en vigueur : périmée, `ConsentTextStale` (m379). La garde de 34a (textes publiés) passe **avant** la transaction (m378) :
 *   elle journalise son refus, qu'une annulation ferait disparaître.
 * - **Effacer** (valeur nulle ou vide) : vide la valeur, garde la ligne et les consentements (preuve) ; jamais de
 *   consentement exigé pour retirer une donnée, ni de texte publié.
 *
 * Une personne inconnue, d'un autre mariage ou supprimée lève `ModelNotFoundException` (aucun oracle d'existence, S5).
 * Rien n'est journalisé ici avec la valeur : la santé ne sort jamais dans le journal. Quand un organisateur agit (`$actor`), la
 * correction ou l'effacement entre au journal d'audit avec la personne et l'acteur, sans la valeur (m389).
 *
 * @throws ModelNotFoundException
 * @throws PersonHealthRefused
 * @throws ConsentTextUnpublished
 * @throws ConsentTextStale
 */
final readonly class RecordPersonHealth
{
    public function __construct(private RequirePublishedHealthConsentTexts $requireTexts, private RecordConsent $recordConsent, private Atomically $atomically, private RecordAuditEvent $audit) {}

    public function __invoke(string $personId, PersonHealthInput $input, ?User $actor = null): void
    {
        $value = $input->allergies === null ? null : trim($input->allergies);
        $value = $value === '' ? null : $value;

        if ($value !== null) {
            if (mb_strlen($value) > PersonHealthRefused::MAX_LENGTH) {
                throw PersonHealthRefused::tooLong();
            }

            $this->requireConsents($personId, $input);
            ($this->requireTexts)($actor);
        }

        ($this->atomically)(function () use ($personId, $value, $input, $actor): void {
            $this->write($personId, $value, $input);

            if ($actor !== null) {
                ($this->audit)($value === null ? AuditAction::PersonHealthCleared : AuditAction::PersonHealthCorrected, $actor, null, ['person_id' => $personId]);
            }
        });
    }

    private function requireConsents(string $personId, PersonHealthInput $input): void
    {
        if ($input->consent !== true || $input->consentTextId === null) {
            throw PersonHealthRefused::consentMissing();
        }

        if ($input->enteredBy !== null && $input->enteredBy !== $personId && ($input->onBehalfConsent !== true || $input->onBehalfTextId === null)) {
            throw PersonHealthRefused::onBehalfConsentMissing();
        }
    }

    private function write(string $personId, ?string $value, PersonHealthInput $input): void
    {
        $person = Person::query()->findOrFail($personId);
        $health = PersonHealth::query()->where('person_id', $person->id)->first();

        if ($value === null) {
            $health?->forceFill(['allergies' => null])->save();

            return;
        }

        $filler = null;

        if ($input->enteredBy !== null && $input->enteredBy !== $person->id) {
            $filler = Person::query()->findOrFail($input->enteredBy);

            if ($filler->household_id !== $person->household_id) {
                throw PersonHealthRefused::notSameHousehold();
            }
        }

        // Les versions sont revalidées avant d'écrire la valeur : une version périmée annule toute la transaction.
        ($this->recordConsent)($person->id, 'health_allergies', (string) $input->consentTextId);

        if ($filler instanceof Person) {
            ($this->recordConsent)($filler->id, 'health_on_behalf', (string) $input->onBehalfTextId);
        }

        ($health ?? new PersonHealth)->forceFill(['person_id' => $person->id, 'allergies' => $value])->save();
    }
}
