<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Exceptions;

use InvalidArgumentException;

/**
 * Saisie de création d'un mariage refusée (prénom vide, trop long ou sur plusieurs lignes, date illisible). Rien n'est écrit.
 * `$field` nomme le champ fautif de `NewWeddingInput` (`partner_one`, `partner_two`, `wedding_date`) : un formulaire s'en sert
 * pour poser l'erreur sous le bon champ (m296).
 */
final class InvalidWeddingInput extends InvalidArgumentException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct("The {$field} of the wedding is not valid.");
    }

    public static function for(string $field): self
    {
        return new self($field);
    }
}
