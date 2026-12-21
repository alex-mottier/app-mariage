<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Compliance\Public\Queries\ShowConsentText;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Data\EventData;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\HouseholdReferent;
use App\Domains\Guests\Internal\PersonHealth;
use App\Domains\Guests\Internal\RsvpDeadline;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Data\HealthTextData;
use App\Domains\Guests\Public\Data\HouseholdHealthFormData;
use App\Domains\Guests\Public\Data\HouseholdRsvpData;
use App\Domains\Guests\Public\Data\RsvpCompanionData;
use App\Domains\Guests\Public\Data\RsvpEventAnswerData;
use App\Domains\Guests\Public\Data\RsvpPersonData;

/**
 * Query : ce que le foyer de la session peut répondre, et ce qu'il a déjà répondu (tâche 32a ; lue par l'écran de la 32b). L'appelant
 * donne le foyer de la session, jamais un identifiant de la requête. Un événement n'y figure que s'il est invité à au moins une
 * personne du foyer, non supprimé et ouvert aux réponses (m85, m102) : c'est la même règle que celle de `SubmitRsvp`. Foyer inconnu,
 * supprimé ou d'un autre mariage : `null` (S5). Le +1 d'une personne (32d) est une personne du foyer comme les autres (ses événements sont ceux de celle qui l'amène) ; `companions` dit qui a droit à un +1 et ce qui est saisi. Renvoie un DTO sans coordonnées (S8) ni valeur de santé : seulement « allergie déjà renseignée » par personne (34b2, S12, m88).
 */
final readonly class ShowHouseholdRsvp
{
    public function __construct(private InvitedEvents $invited, private RsvpDeadline $deadline, private ShowConsentText $texts, private HouseholdReferent $referent) {}

    public function __invoke(string $householdId): ?HouseholdRsvpData
    {
        $invited = ($this->invited)($householdId);

        if ($invited === null) {
            return null;
        }

        /** @var array<string, EventData> $open */
        $open = [];

        foreach ($invited->events as $event) {
            if ($event->rsvpEnabled) {
                $open[$event->id] = $event;
            }
        }

        $personIds = array_keys($invited->eventIdsByPerson);
        /** @var array<string, AttendanceStatus> $statuses */
        $statuses = [];

        if ($personIds !== [] && $open !== []) {
            foreach (Attendance::query()->whereIn('person_id', $personIds)->whereIn('event_id', array_keys($open))->get() as $attendance) {
                $statuses[$attendance->person_id.'|'.$attendance->event_id] = $attendance->status;
            }
        }

        $people = Person::query()->whereIn('id', $personIds)->orderBy('id')->get();
        $ordered = $people->filter(fn (Person $person): bool => $person->kind === PersonKind::Adult)
            ->concat($people->filter(fn (Person $person): bool => $person->kind !== PersonKind::Adult));

        // Seulement les identifiants : la colonne chiffrée n'est jamais lue ici (m88).
        $withAllergies = $personIds === [] ? [] : PersonHealth::query()->whereIn('person_id', $personIds)->whereNotNull('allergies')->get(['person_id'])->mapWithKeys(fn (PersonHealth $health): array => [$health->person_id => true])->all();
        $rows = [];
        $companions = [];
        $used = [];
        $plusOneOf = $people->whereNotNull('plus_one_of')->keyBy('plus_one_of');

        foreach ($ordered as $person) {
            $answers = [];

            foreach ($invited->eventIdsByPerson[$person->id] ?? [] as $eventId) {
                if (isset($open[$eventId])) {
                    $answers[] = new RsvpEventAnswerData($eventId, $statuses[$person->id.'|'.$eventId] ?? null);
                    $used[$eventId] = true;
                }
            }

            if ($answers !== []) {
                $rows[] = new RsvpPersonData($person->id, trim($person->first_name), $person->kind !== PersonKind::Adult, $answers, isset($withAllergies[$person->id]));

                if ($person->plus_one_allowed && $person->plus_one_of === null) {
                    $plusOne = $plusOneOf->get($person->id);
                    $lastName = $plusOne instanceof Person ? trim((string) $plusOne->last_name) : '';
                    $companions[] = new RsvpCompanionData($person->id, trim($person->first_name), $plusOne instanceof Person ? trim($plusOne->first_name) : null, $lastName === '' ? null : $lastName, $plusOne instanceof Person ? $plusOne->id : null);
                }
            }
        }

        return new HouseholdRsvpData(
            $this->deadline->day(),
            $this->deadline->isOpen(),
            array_values(array_filter($open, fn (EventData $event): bool => isset($used[$event->id]))),
            $rows,
            $companions,
            $this->healthForm($householdId),
        );
    }

    private function healthForm(string $householdId): ?HouseholdHealthFormData
    {
        $allergies = ($this->texts)('health_allergies');
        $onBehalf = ($this->texts)('health_on_behalf');

        if ($allergies === null || $onBehalf === null) {
            return null;
        }

        return new HouseholdHealthFormData(
            new HealthTextData($allergies->id, $allergies->version, $allergies->body),
            new HealthTextData($onBehalf->id, $onBehalf->version, $onBehalf->body),
            $this->referent->of($householdId),
        );
    }
}
