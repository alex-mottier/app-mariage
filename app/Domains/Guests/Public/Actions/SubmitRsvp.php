<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Actions;

use App\Domains\Guests\Internal\Attendance;
use App\Domains\Guests\Internal\RsvpDeadline;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Data\AccessKind;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Data\RsvpAnswerInput;
use App\Domains\Guests\Public\Data\RsvpRefusal;
use App\Domains\Guests\Public\Exceptions\RsvpRefused;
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
 * @throws RsvpRefused
 */
final readonly class SubmitRsvp
{
    public function __construct(
        private InvitedEvents $invited,
        private RsvpDeadline $deadline,
        private RecordAccess $access,
        private SerializedPerWedding $serialized,
    ) {}

    /**
     * @param  list<RsvpAnswerInput>  $answers
     */
    public function __invoke(string $householdId, array $answers): void
    {
        if (! $this->deadline->isOpen()) {
            throw new RsvpRefused(RsvpRefusal::Closed);
        }

        ($this->serialized)('rsvp', function () use ($householdId, $answers): void {
            // Contrôles sous le verrou (32d) : un accompagnant retiré entre-temps (même verrou) n'a plus de réponse à recevoir.
            $rows = $this->checked($householdId, $answers);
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
            $submission->answers = array_map(
                static fn (array $row): array => ['person_id' => $row['person_id'], 'event_id' => $row['event_id'], 'status' => $row['status']->value],
                $rows,
            );
            $submission->save();

            ($this->access)($householdId, AccessKind::Answered);
        });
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
