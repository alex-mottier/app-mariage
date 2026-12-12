<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;

/**
 * La date limite de réponse du mariage du contexte et son état (tâche 38b, S8) : rien d'autre (ni prénom, ni réponse).
 * `deadline` : le dernier jour compris (`Y-m-d`), ou `null` sans date ; `open` : toujours vrai sans date.
 */
final class RsvpDeadlineData extends Data
{
    public function __construct(public ?string $deadline, public bool $open) {}
}
