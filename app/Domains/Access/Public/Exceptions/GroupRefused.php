<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Exceptions;

use RuntimeException;

/**
 * Création de groupe refusée : nom déjà pris dans le mariage, ou plafond de groupes atteint. Rien n'a été écrit.
 * Le message ne répète jamais le nom demandé. `isNameTaken()` distingue les deux cas pour le message d'interface.
 */
final class GroupRefused extends RuntimeException
{
    private bool $nameTaken = false;

    public static function nameTaken(): self
    {
        $refused = new self('A group with this name already exists in the wedding.');
        $refused->nameTaken = true;

        return $refused;
    }

    public static function limitReached(int $max): self
    {
        return new self("The wedding is limited to {$max} groups.");
    }

    public function isNameTaken(): bool
    {
        return $this->nameTaken;
    }
}
