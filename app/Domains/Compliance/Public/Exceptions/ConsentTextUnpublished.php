<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Exceptions;

use RuntimeException;

/**
 * Aucune version publiée du texte d'une finalité de santé (34a, S12) : sans texte, il n'y a rien à accepter, donc rien
 * à enregistrer. Le message ne porte que la finalité (une constante), jamais une donnée de personne.
 */
final class ConsentTextUnpublished extends RuntimeException
{
    public function __construct(public readonly string $purpose)
    {
        parent::__construct("No published consent text for the purpose \"{$purpose}\".");
    }
}
