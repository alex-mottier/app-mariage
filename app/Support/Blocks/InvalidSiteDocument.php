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

    /** @return list<string> chemin de chaque champ de texte plus long que son plafond (ex. `/fr/content/0/props/body`) */
    public function tooLongFields(): array
    {
        $paths = [];

        foreach ($this->errors as $error) {
            if (str_ends_with($error, ': maxLength')) {
                $paths[] = substr($error, 0, -strlen(': maxLength'));
            }
        }

        return array_values(array_unique($paths));
    }
}
