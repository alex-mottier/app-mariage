<?php

declare(strict_types=1);

namespace App\Domains\Core\Public;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Une personne est adulte ou enfant (tâche 24a) : la distinction sert aux menus et aux effectifs, jamais à restreindre
 * une réponse. Valeur stockée dans `people.kind`.
 */
#[TypeScript]
enum PersonKind: string
{
    case Adult = 'adult';
    case Child = 'child';
}
