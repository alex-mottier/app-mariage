<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use App\Domains\Compliance\Internal\RetentionCatalog;
use Carbon\CarbonImmutable;
use DateInterval;
use InvalidArgumentException;

/**
 * Action : une intention métier, une classe invocable, entrées typées, aucune dépendance au HTTP.
 * Utilisable par un contrôleur, un job ou une future API mobile.
 */
final readonly class ComputePurgeDate
{
    public function __construct(private RetentionCatalog $catalog) {}

    public function __invoke(string $ruleKey, CarbonImmutable $anchor): CarbonImmutable
    {
        $rule = $this->catalog->find($ruleKey)
            ?? throw new InvalidArgumentException("Unknown retention rule \"{$ruleKey}\".");

        return $anchor->add(new DateInterval($rule->interval));
    }
}
