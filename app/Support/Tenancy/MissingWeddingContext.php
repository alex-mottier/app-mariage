<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Une requête, un job ou une commande a touché une donnée de mariage sans mariage courant. C'est un défaut de code
 * (route sans résolution du contexte) : jamais rendu en 404 ni ignoré, jamais « pas de filtre » (S5, fail-closed).
 */
final class MissingWeddingContext extends LogicException
{
    public static function create(): self
    {
        return new self('No wedding context: refusing to touch wedding data without one (fail-closed).');
    }
}
