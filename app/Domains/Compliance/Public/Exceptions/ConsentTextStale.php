<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Exceptions;

use RuntimeException;

/**
 * Le consentement porte sur une version qui n'est plus (ou n'a jamais été) la version en vigueur du texte (m379) : la
 * personne n'a pas vu le texte actuel, rien n'est enregistré. Le message ne porte que la finalité.
 */
final class ConsentTextStale extends RuntimeException
{
    public function __construct(public readonly string $purpose)
    {
        parent::__construct("The consent text for the purpose \"{$purpose}\" is not the current version.");
    }
}
