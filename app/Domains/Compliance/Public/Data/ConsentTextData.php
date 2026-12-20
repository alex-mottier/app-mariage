<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use Spatie\LaravelData\Data;

/**
 * Une version d'un texte de consentement, telle qu'elle est lue ailleurs que dans le domaine (44b).
 */
final class ConsentTextData extends Data
{
    public function __construct(
        public string $id,
        public string $purpose,
        public int $version,
        public string $body,
        public string $publishedAt,
    ) {}
}
