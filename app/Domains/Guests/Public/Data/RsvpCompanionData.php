<?php

declare(strict_types=1);

namespace App\Domains\Guests\Public\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Accompagnant (+1) d'une personne du foyer de la session qui y a droit (32d), pour l'écran « Répondre ». `personId` : la personne
 * qui l'amène (jamais lui-même) ; `firstName` et `lastName` : l'accompagnant déjà saisi, ou `null` s'il n'y en a pas ; `plusOneId` : l'identifiant de cette personne (pour ne pas envoyer de réponse à un +1 qu'on retire). Un nom de
 * famille n'est rendu qu'au foyer qui l'a saisi (S8) ; ni contact ni santé.
 */
#[TypeScript]
final class RsvpCompanionData extends Data
{
    public function __construct(public string $personId, public string $bringerFirstName, public ?string $firstName, public ?string $lastName, public ?string $plusOneId = null) {}
}
