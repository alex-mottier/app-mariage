<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Domains\Compliance\Public\Data\RetentionRuleData;
use Illuminate\Contracts\Config\Repository;

/**
 * Lecture des règles dans `config/compliance.php`. Interne : les autres domaines passent par la Query publique.
 */
final readonly class RetentionCatalog
{
    public function __construct(private Repository $config) {}

    /**
     * @return list<RetentionRuleData>
     */
    public function all(): array
    {
        /** @var array<string, array{days: int, anchor: string}> $rules */
        $rules = $this->config->get('compliance.retention', []);

        $result = [];

        foreach ($rules as $key => $rule) {
            $result[] = new RetentionRuleData($key, $rule['days'], $rule['anchor']);
        }

        return $result;
    }

    public function find(string $key): ?RetentionRuleData
    {
        foreach ($this->all() as $rule) {
            if ($rule->key === $key) {
                return $rule;
            }
        }

        return null;
    }
}
