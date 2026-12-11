<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une personne du foyer de la session et ses événements répondables, dans l'ordre du jour. Ni nom de famille, ni contact, ni
 * santé (S8, S12) : le prénom suffit à l'écran.
 */
#[TypeScript]
final class RsvpPersonData extends Data
{
    /**
     * @param  list<RsvpEventAnswerData>  $answers
     */
    public function __construct(public string $id, public string $firstName, public bool $isChild, public array $answers) {}
}
