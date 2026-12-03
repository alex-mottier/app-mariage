<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Écriture d'une ligne d'un autre mariage que le mariage courant (ou déplacement d'une ligne vers un autre mariage).
 */
final class WeddingContextMismatch extends LogicException
{
    public static function forWrite(string $expected, string $actual): self
    {
        return new self("Refusing to write a row of wedding [{$actual}] in the context of wedding [{$expected}].");
    }

    public static function forContextChange(string $current, string $requested): self
    {
        return new self("Refusing to replace the context of wedding [{$current}] by wedding [{$requested}].");
    }

    public static function forMove(): self
    {
        return new self('Refusing to move a row to another wedding.');
    }

    public static function forForeignRow(string $expected, string $actual, string $operation): self
    {
        return new self("Refusing to {$operation} a row of wedding [{$actual}] in the context of wedding [{$expected}].");
    }
}
