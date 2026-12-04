<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use RuntimeException;

/**
 * Document de site refusé : JSON Schema non respecté, identifiants de blocs dupliqués, langue absente. Les messages
 * décrivent le chemin et la règle, jamais la valeur reçue (le contenu peut être personnel).
 */
final class InvalidSiteDocument extends RuntimeException
{
    /** @param  list<string>  $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid site document: '.implode('; ', $errors));
    }
}
