<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Public\Data\EventInput;
use App\Domains\Core\Public\Exceptions\EventLimitReached;
use App\Domains\Core\Public\Queries\CountRemainingEventSlots;
use App\Support\Tenancy\SerializedPerWedding;

/**
 * Action : crée plusieurs événements d'un coup à partir de leur nom (l'état vide de l'écran : « choisir les moments en deux
 * gestes »). Heure et lieu viennent après. Tout est créé ou rien, et le plafond d'événements du mariage (m87) n'est jamais dépassé : le lot entier est refusé s'il ne tient pas. Renvoie les identifiants dans l'ordre des noms.
 *
 * @throws EventLimitReached
 */
final readonly class CreateEvents
{
    public function __construct(private SerializedPerWedding $serialized, private CreateEvent $create) {}

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public function __invoke(array $names): array
    {
        return ($this->serialized)(CountRemainingEventSlots::LOCK, fn (): array => array_map(
            fn (string $name): string => ($this->create)(new EventInput($name)),
            $names,
        ));
    }
}
