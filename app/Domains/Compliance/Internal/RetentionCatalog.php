<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Domains\Compliance\Public\Data\RetentionAnchor;
use App\Domains\Compliance\Public\Data\RetentionRuleData;
use DateInterval;
use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use Throwable;

/**
 * Lecture des règles dans `config/compliance.php`. Interne : les autres domaines passent par la Query publique.
 */
final readonly class RetentionCatalog
{
    public function __construct(private Repository $config) {}

    /**
     * @return list<RetentionRuleData>
     *
     * @throws InvalidArgumentException si une règle de la config est incomplète, ou si son ancre ou sa durée est invalide
     */
    public function all(): array
    {
        /** @var array<string, array<string, mixed>> $rules */
        $rules = $this->config->get('compliance.retention', []);

        $result = [];

        foreach ($rules as $key => $rule) {
            $interval = $rule['interval'] ?? null;
            $anchor = is_string($rule['anchor'] ?? null) ? RetentionAnchor::tryFrom($rule['anchor']) : null;

            if (! is_string($interval) || $anchor === null) {
                throw new InvalidArgumentException("Retention rule \"{$key}\" needs a string interval and a valid anchor.");
            }

            try {
                new DateInterval($interval);
            } catch (Throwable) {
                throw new InvalidArgumentException("Retention rule \"{$key}\" has an invalid ISO 8601 interval.");
            }

            $result[] = new RetentionRuleData($key, $interval, $anchor);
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
