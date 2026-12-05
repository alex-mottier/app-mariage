<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Domains\Compliance\Public\AuditAction;
use BackedEnum;
use InvalidArgumentException;

/**
 * Liste blanche de `meta` (S12) : refuse toute clé hors de `AuditAction::metaSchema()` (correspondance exacte, donc une
 * clé à homoglyphe est inconnue) et toute valeur qui n'a pas le type déclaré. Premier filet ; `AuditMetaSanitizer`
 * reste le second.
 */
final class AuditMetaValidator
{
    /**
     * @param  array<array-key, mixed>  $meta
     * @return array<string, scalar>
     */
    public function validate(AuditAction $action, array $meta): array
    {
        $schema = $action->metaSchema();
        $clean = [];

        foreach ($meta as $key => $value) {
            if (! is_string($key) || ! array_key_exists($key, $schema)) {
                throw new InvalidArgumentException(sprintf('Audit meta key "%s" is not allowed for %s.', (string) $key, $action->value));
            }

            $clean[$key] = $this->check($action, $key, $schema[$key], $value);
        }

        return $clean;
    }

    /**
     * @param  string|list<string>  $type
     */
    private function check(AuditAction $action, string $key, string|array $type, mixed $value): string|int|bool
    {
        $valid = null;

        if (is_array($type)) {
            $valid = is_string($value) && in_array($value, $type, true) ? $value : null;
        } elseif ($type === 'uuid') {
            $valid = is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/', $value) === 1 ? $value : null;
        } elseif ($type === 'int') {
            $valid = is_int($value) ? $value : null;
        } elseif ($type === 'bool') {
            $valid = is_bool($value) ? $value : null;
        } elseif (is_subclass_of($type, BackedEnum::class)) {
            $case = $value instanceof $type ? $value : (is_string($value) || is_int($value) ? $type::tryFrom($value) : null);
            $valid = $case instanceof BackedEnum ? $case->value : null;
        }

        return $valid ?? throw new InvalidArgumentException(sprintf('Audit meta "%s" has an invalid value for %s.', $key, $action->value));
    }
}
