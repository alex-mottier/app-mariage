<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use Spatie\LaravelData\Data;

/**
 * Règle de conservation exposée aux autres domaines (DTO immuable, aucun modèle).
 */
final class RetentionRuleData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly int $days,
        public readonly string $anchor,
    ) {}
}
