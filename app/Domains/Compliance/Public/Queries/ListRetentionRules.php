<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Queries;

use App\Domains\Compliance\Internal\RetentionCatalog;
use App\Domains\Compliance\Public\Data\RetentionRuleData;

/**
 * Query : lit, ne modifie rien, renvoie des DTO.
 */
final readonly class ListRetentionRules
{
    public function __construct(private RetentionCatalog $catalog) {}

    /**
     * @return list<RetentionRuleData>
     */
    public function __invoke(): array
    {
        return $this->catalog->all();
    }
}
