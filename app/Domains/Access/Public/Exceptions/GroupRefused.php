<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Exceptions;

use RuntimeException;

/**
 * Création de groupe refusée : nom déjà pris dans le mariage, ou plafond de groupes atteint. Rien n'a été écrit.
 * Le message ne répète jamais le nom demandé.
 */
final class GroupRefused extends RuntimeException
{
    public static function nameTaken(): self
    {
        return new self('A group with this name already exists in the wedding.');
    }

    public static function limitReached(int $max): self
    {
        return new self("The wedding is limited to {$max} groups.");
    }
}
