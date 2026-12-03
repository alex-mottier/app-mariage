<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Un job a démarré sans mariage exploitable : pas de `wedding_id` dans son payload, mariage disparu, ou job qui n'est
 * pas un `WeddingJob`. Défaut de code ou donnée orpheline : le job échoue, sans nouvel essai (S6).
 */
final class JobWithoutWedding extends LogicException
{
    public static function missing(object $job): self
    {
        return new self(sprintf('Job %s carries no wedding_id: refusing to run it without a wedding context.', $job::class));
    }

    public static function unknown(object $job, string $weddingId): self
    {
        return new self(sprintf('Job %s targets wedding %s, which does not exist: refusing to run it.', $job::class, $weddingId));
    }
}
