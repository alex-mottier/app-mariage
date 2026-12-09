<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Public\Data\EventInput;
use App\Support\Database\Atomically;

/**
 * Action : crée plusieurs événements d'un coup à partir de leur nom (l'état vide de l'écran : « choisir les moments en deux
 * gestes »). Heure et lieu viennent après. Tout est créé ou rien. Renvoie les identifiants dans l'ordre des noms.
 */
final readonly class CreateEvents
{
    public function __construct(private Atomically $atomically, private CreateEvent $create) {}

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public function __invoke(array $names): array
    {
        return ($this->atomically)(fn (): array => array_map(
            fn (string $name): string => ($this->create)(new EventInput($name)),
            $names,
        ));
    }
}
