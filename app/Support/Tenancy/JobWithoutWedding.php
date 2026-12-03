<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use LogicException;

/**
 * Un job a démarré sans mariage exploitable : pas de `wedding_id` dans son payload (ou pas un UUID), mariage disparu,
 * job qui n'est pas un `WeddingJob`, ou modèle d'un autre mariage. Défaut de code ou donnée orpheline : le job échoue,
 * sans nouvel essai (S6).
 */
final class JobWithoutWedding extends LogicException
{
    public static function missing(object $job): self
    {
        return new self(sprintf('Job %s carries no wedding_id: refusing to run it without a wedding context.', $job::class));
    }

    public static function malformed(object $job): self
    {
        return new self(sprintf('Job %s carries a wedding_id that is not a UUID: refusing to run it.', $job::class));
    }

    public static function tooDeep(object $job): self
    {
        return new self(sprintf('Job %s carries data nested too deeply to check that it belongs to the job wedding: refusing to run it.', $job::class));
    }

    public static function unknown(object $job, string $weddingId): self
    {
        return new self(sprintf('Job %s targets wedding %s, which does not exist: refusing to run it.', $job::class, $weddingId));
    }

    public static function foreignModel(object $job, string $model, string $weddingId): self
    {
        return new self(sprintf('Job %s carries a %s of wedding %s, not the wedding of the job: refusing to run it.', $job::class, $model, $weddingId));
    }
}
