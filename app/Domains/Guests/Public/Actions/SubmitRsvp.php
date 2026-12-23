<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Compliance\Public\Exceptions\ConsentTextStale;
use App\Domains\Compliance\Public\Exceptions\ConsentTextUnpublished;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\CompanionWriter;
use App\Domains\Guests\Internal\HouseholdReferent;
use App\Domains\Guests\Internal\RsvpDeadline;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Data\CompanionChange;
use App\Domains\Guests\Public\Data\HealthChange;
use App\Domains\Guests\Public\Data\PersonHealthInput;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\PersonHealthRefused;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
use App\Domains\Guests\Public\Queries\CountRemainingGuestSlots;
use App\Domains\Guests\Public\Queries\InvitedEvents;
use App\Support\Tenancy\SerializedPerWedding;
use Illuminate\Support\Str;

/**
 * Action : enregistre les réponses d'un foyer, par personne et par événement (tâche 32a, S3, S5, S12, m85, m102). L'appelant donne le
 * foyer de **la session invité**, jamais un identifiant venu de la requête. Tout est vérifié avant la première écriture, puis écrit
 * dans une transaction sérialisée par mariage (deux envois simultanés ne se heurtent pas à l'unicité) : une réponse refusée n'écrit rien.
 *
 * Refus (`RsvpRefused`) : date limite passée (`Closed`) ; envoi vide ou en double, foyer inconnu, personne hors du foyer, événement
 * absent de `eventIdsByPerson[<personne>]` (autre groupe, exception négative), supprimé ou fermé aux réponses (`Refused`).
 * Modifier une réponse = renvoyer, jusqu'à la date limite (la ligne est remplacée, chaque envoi s'ajoute au journal). Le journal
 * `rsvp_submissions` ne reçoit que des identifiants et le statut ; l'envoi est noté au journal des accès (`Answered`, 28b).
 *
 * Un seul envoi (32d, décision d'Alex) : `$companions` porte aussi l'accompagnant de chaque personne qui y a droit (il vient, avec
 * son nom, ou elle vient seule). Il est écrit dans la même transaction que les réponses, sous les verrous `guests`, `plus-one` puis
 * `rsvp` dans cet ordre (jamais l'inverse) ; un refus (prénom manquant, nom invalide, plus de place, délai) annule tout. Les
 * réponses d'un +1 qui vient d'être créé valent « Oui » à tous ses événements ouverts, comme celles des autres avant qu'on y touche ;
 * l'invité ne peut pas les envoyer, il n'en connaît pas encore l'identifiant.
 *
 * Allergies (34b2, S12, m387) : `$health` porte, par personne du foyer, une saisie, une correction ou un effacement. Elles passent par
 * `RecordPersonHealth`, jamais par `rsvp_submissions` ni par le journal ; la personne doit être du foyer de la session, et c'est le
 * serveur qui fixe qui saisit (`HouseholdReferent`), jamais la requête. Elles s'écrivent avant les réponses (un consentement refusé
 * n'écrit alors aucune réponse) ; une correction ou un effacement seul (sans réponse) reste possible après la date limite.
 *
 * @throws RsvpRefused
 */
final readonly class SubmitRsvp
{
    public function __construct(
        private InvitedEvents $invited,
        private RsvpDeadline $deadline,
        private RecordAccess $access,
        private SerializedPerWedding $serialized,
        private CompanionWriter $companions,
        private RecordPersonHealth $recordHealth,
        private HouseholdReferent $referent,
    ) {}

    /**
     * @param  list<RsvpAnswerInput>  $answers
     * @param  list<CompanionChange>  $companions
     * @param  list<HealthChange>  $health
     */
    public function __invoke(string $householdId, array $answers, array $companions = [], array $health = []): void
    {
        $healthOnly = $answers === [] && $companions === [] && $health !== [];

        if (! $healthOnly && ! $this->deadline->isOpen()) {
            throw new RsvpRefused(RsvpRefusal::Closed);
        }

        $this->writeHealth($householdId, $health);

        if ($healthOnly) {
            return;
        }

        $write = fn (): mixed => ($this->serialized)('rsvp', function () use ($householdId, $answers, $companions): bool {
            $this->write($householdId, $answers, $companions);

            return true;
        });

        // L'ordre des verrous est le même partout : `guests`, `plus-one`, `rsvp`. Sans accompagnant, `rsvp` suffit (rien à créer).
        if ($companions === []) {
            $write();

            return;
        }

        ($this->serialized)(CountRemainingGuestSlots::LOCK, fn () => ($this->serialized)(SetPlusOneAllowance::LOCK, $write));
    }

    /**
     * @param  list<HealthChange>  $health
     *
     * @throws RsvpRefused
     */
    private function writeHealth(string $householdId, array $health): void
    {
        if ($health === []) {
            return;
        }

        $householdId = strtolower($householdId);
        $members = Person::query()->where('household_id', $householdId)->get(['id'])->map(fn (Person $person): string => strtolower($person->id))->all();
        $seen = [];

        foreach ($health as $change) {
            $personId = strtolower($change->personId);

            if (isset($seen[$personId]) || ! in_array($personId, $members, true)) {
                throw new RsvpRefused(RsvpRefusal::HealthRefused, $personId);
            }

            $seen[$personId] = true;
        }

        $referent = $this->referent->of($householdId);

        foreach ($health as $change) {
            $personId = strtolower($change->personId);

            // Sans référent (aucun adulte hors +1), un enfant ne saisit jamais pour lui-même : refus avant toute écriture (A1).
            if ($referent === null && Person::query()->whereKey($personId)->where('kind', PersonKind::Child->value)->exists()) {
                throw new RsvpRefused(RsvpRefusal::HealthOnBehalf, $personId);
            }
        }

        foreach ($health as $change) {
            $personId = strtolower($change->personId);

            try {
                // `enteredBy` : le serveur, jamais la requête (m387). Soi-même : `null` ; jamais `null` pour un enfant (A1).
                ($this->recordHealth)($personId, new PersonHealthInput(
                    $change->allergies,
                    $change->consent,
                    $change->consentTextId,
                    $referent === $personId ? null : $referent,
                    $change->onBehalfConsent,
                    $change->onBehalfTextId,
                ));
            } catch (PersonHealthRefused $refused) {
                throw new RsvpRefused(match ($refused->reason) {
                    'consent' => RsvpRefusal::HealthConsent,
                    'on_behalf' => RsvpRefusal::HealthOnBehalf,
                    'too_long' => RsvpRefusal::HealthTooLong,
                    default => RsvpRefusal::HealthRefused,
                }, $personId);
            } catch (ConsentTextStale) {
                throw new RsvpRefused(RsvpRefusal::HealthStale, $personId);
            } catch (ConsentTextUnpublished) {
                throw new RsvpRefused(RsvpRefusal::HealthUnavailable, $personId);
            }
        }
    }

    /**
     * @param  list<RsvpAnswerInput>  $answers
     * @param  list<CompanionChange>  $companions
     *
     * @throws RsvpRefused
     */
    private function write(string $householdId, array $answers, array $companions): void
    {
        // Contrôles sous le verrou (32d) : un accompagnant retiré entre-temps (même verrou) n'a plus de réponse à recevoir.
        $changes = $this->applyCompanions($householdId, $companions);
        $created = [];

        foreach ($changes as $change) {
            if ($change['companion'] === 'added') {
                $created[] = $change['person_id'];
            }
        }

        $rows = [...$this->checked($householdId, $answers), ...$this->defaults($householdId, $created)];
        $householdId = strtolower($householdId);

        foreach ($rows as $row) {
            $attendance = Attendance::query()->where('event_id', $row['event_id'])->where('person_id', $row['person_id'])->first() ?? new Attendance;
            $attendance->event_id = $row['event_id'];
            $attendance->person_id = $row['person_id'];
            $attendance->answered_by_household_id = $householdId;
            $attendance->status = $row['status'];
            $attendance->save();
        }

        $submission = new RsvpSubmission;
        $submission->household_id = $householdId;
        $submission->answers = [
            ...array_map(
                static fn (array $row): array => ['person_id' => $row['person_id'], 'event_id' => $row['event_id'], 'status' => $row['status']->value],
                $rows,
            ),
            ...$changes,
        ];
        $submission->save();

        ($this->access)($householdId, AccessKind::Answered);
    }

    /**
     * @param  list<CompanionChange>  $companions
     * @return list<array{companion: 'added'|'renamed'|'removed', person_id: string}> les changements de +1 de cet envoi (m174)
     *
     * @throws RsvpRefused
     */
    private function applyCompanions(string $householdId, array $companions): array
    {
        $changes = [];
        $seen = [];

        foreach ($companions as $change) {
            $bringer = strtolower($change->personId);

            if (isset($seen[$bringer])) {
                throw new RsvpRefused(RsvpRefusal::Refused, $bringer);
            }

            $seen[$bringer] = true;
            $applied = ($this->companions)($householdId, $change);

            if ($applied !== null) {
                $changes[] = $applied;
            }
        }

        return $changes;
    }

    /**
     * Un +1 qui vient d'être créé : « Oui » à chacun de ses événements ouverts aux réponses.
     *
     * @param  list<string>  $created
     * @return list<array{person_id: string, event_id: string, status: AttendanceStatus}>
     */
    private function defaults(string $householdId, array $created): array
    {
        $invited = $created === [] ? null : ($this->invited)($householdId);
        $open = [];

        foreach ($invited->events ?? [] as $event) {
            if ($event->rsvpEnabled) {
                $open[$event->id] = true;
            }
        }

        $rows = [];

        foreach ($created as $personId) {
            foreach ($invited->eventIdsByPerson[$personId] ?? [] as $eventId) {
                if (isset($open[$eventId])) {
                    $rows[] = ['person_id' => $personId, 'event_id' => $eventId, 'status' => AttendanceStatus::Yes];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  list<RsvpAnswerInput>  $answers
     * @return list<array{person_id: string, event_id: string, status: AttendanceStatus}>
     *
     * @throws RsvpRefused
     */
    private function checked(string $householdId, array $answers): array
    {
        if (! $this->deadline->isOpen()) {
            throw new RsvpRefused(RsvpRefusal::Closed);
        }

        $invited = Str::isUuid($householdId) ? ($this->invited)($householdId) : null;

        if ($invited === null || $answers === []) {
            throw new RsvpRefused(RsvpRefusal::Refused);
        }

        $open = [];

        foreach ($invited->events as $event) {
            if ($event->rsvpEnabled) {
                $open[$event->id] = true;
            }
        }

        $seen = [];
        $rows = [];

        foreach ($answers as $answer) {
            $personId = strtolower($answer->personId);
            $eventId = strtolower($answer->eventId);
            $key = $personId.'|'.$eventId;

            if (isset($seen[$key]) || ! isset($open[$eventId]) || ! in_array($eventId, $invited->eventIdsByPerson[$personId] ?? [], true)) {
                throw new RsvpRefused(RsvpRefusal::Refused);
            }

            $seen[$key] = true;
            $rows[] = ['person_id' => $personId, 'event_id' => $eventId, 'status' => $answer->attending ? AttendanceStatus::Yes : AttendanceStatus::No];
        }

        return $rows;
    }
}
