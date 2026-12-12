<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Un envoi de réponses d'un foyer (tâche 35a) : sa date (`c`), ses réponses et ses changements d'accompagnant. */
#[TypeScript]
final class HouseholdSubmissionData extends Data
{
    /**
     * @param  list<SubmissionAnswerData>  $answers
     * @param  list<SubmissionCompanionData>  $companions
     */
    public function __construct(public string $id, public string $sentAt, public array $answers, public array $companions) {}
}
