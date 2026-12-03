<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use Spatie\LaravelData\Data;

/**
 * Règle de conservation exposée aux autres domaines (DTO immuable, aucun modèle).
 * `interval` est une durée ISO 8601 (`PT48H`, `P30D`, `P12M`).
 */
final class RetentionRuleData extends Data
{
    public function __construct(
        public readonly string $key,
        public readonly string $interval,
        public readonly RetentionAnchor $anchor,
    ) {}
}
