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
    /**
     * @param  list<string>  $errors
     * @param  list<string>  $tooLongFields  chemin de chaque champ de texte plus long que son plafond (ex. `/fr/content/0/props/body`)
     */
    public function __construct(public readonly array $errors, public readonly array $tooLongFields = [])
    {
        parent::__construct('Invalid site document: '.implode('; ', $errors));
    }
}
