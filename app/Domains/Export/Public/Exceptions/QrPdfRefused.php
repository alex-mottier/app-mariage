<?php

declare(strict_types=1);

namespace App\Domains\Export\Public\Exceptions;

use RuntimeException;

/**
 * Une demande ou un téléchargement du PDF des QR est refusé. `noLinks` : aucun foyer n'a de lien actif (rien à imprimer,
 * aucun lien n'est créé en douce). `expired` : le PDF a plus de 48 h (S16), son fichier est supprimé. `notReady` : le PDF
 * n'est pas (ou plus) téléchargeable.
 */
final class QrPdfRefused extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct("QR PDF refused: {$reason}.");
    }

    public static function noLinks(): self
    {
        return new self('no_links');
    }

    public static function expired(): self
    {
        return new self('expired');
    }

    public static function notReady(): self
    {
        return new self('not_ready');
    }
}
