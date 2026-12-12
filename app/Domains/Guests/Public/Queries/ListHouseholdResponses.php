<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Queries;

use App\Domains\Core\Internal\Household;
use App\Domains\Core\Internal\Person;
use App\Domains\Core\Public\Queries\ListEvents;
use App\Domains\Guests\Internal\RsvpSubmission;
use App\Domains\Guests\Public\Data\AttendanceStatus;
use App\Domains\Guests\Public\Data\CompanionChangeKind;
use App\Domains\Guests\Public\Data\HouseholdResponseLogData;
use App\Domains\Guests\Public\Data\HouseholdSubmissionData;
use App\Domains\Guests\Public\Data\SubmissionAnswerData;
use App\Domains\Guests\Public\Data\SubmissionCompanionData;
use Illuminate\Support\Str;

/**
 * Query : l'historique des envois de réponses d'un foyer du mariage du contexte, du plus récent au plus ancien (tâche 35a, S5, S8,
 * S12, m174). Lu dans `rsvp_submissions` (identifiants et statut seulement, jamais de santé). Une personne retirée depuis (un +1)
 * ou un événement supprimé n'a plus de nom : le DTO rend `null`. Un foyer inconnu, mal formé, supprimé ou d'un autre mariage
 * rend `null`, sans oracle. Plafonné aux 100 derniers envois.
 */
final readonly class ListHouseholdResponses
{
    public const LIMIT = 100;

    public function __construct(private ListEvents $events) {}

    public function __invoke(string $householdId): ?HouseholdResponseLogData
    {
        $householdId = strtolower($householdId);
        $household = Str::isUuid($householdId) ? Household::query()->find($householdId) : null;

        if (! $household instanceof Household) {
            return null;
        }

        $submissions = RsvpSubmission::query()->where('household_id', $household->id)->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT)->get();
        $people = Person::query()->where('household_id', $household->id)->get()->mapWithKeys(fn (Person $person): array => [$person->id => trim($person->first_name.' '.($person->last_name ?? ''))])->all();
        $events = [];

        foreach (($this->events)()->events as $event) {
            $events[$event->id] = $event->name;
        }

        $data = [];

        foreach ($submissions as $submission) {
            $answers = [];
            $companions = [];

            foreach ($submission->answers as $line) {
                /** @var array<string, string> $entry une réponse ou un changement d'accompagnant, selon ses clés */
                $entry = $line;

                if (isset($entry['companion'])) {
                    $kind = CompanionChangeKind::tryFrom($entry['companion']);

                    if ($kind !== null) {
                        $companions[] = new SubmissionCompanionData($kind, $people[$entry['person_id']] ?? null);
                    }

                    continue;
                }

                $status = isset($entry['status']) ? AttendanceStatus::tryFrom($entry['status']) : null;

                if ($status !== null && isset($entry['event_id'])) {
                    $answers[] = new SubmissionAnswerData($people[$entry['person_id']] ?? null, $events[$entry['event_id']] ?? null, $status);
                }
            }

            $data[] = new HouseholdSubmissionData($submission->id, $submission->created_at?->toIso8601String() ?? '', $answers, $companions);
        }

        return new HouseholdResponseLogData($household->id, $household->name, $data);
    }
}
