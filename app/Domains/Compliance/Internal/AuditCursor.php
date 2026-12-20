<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use InvalidArgumentException;

/**
 * Curseur opaque de la pagination du journal d'audit (55c3) : la position (date, identifiant) du dernier événement lu, dans
 * l'ordre stable `created_at` puis `id` décroissants. Il ne désigne aucune ligne par lui-même : la requête reste bornée au
 * mariage du contexte, donc un curseur d'un autre mariage n'ouvre rien (S5). Un curseur illisible est refusé.
 */
final readonly class AuditCursor
{
    private function __construct(public string $createdAt, public string $id) {}

    public static function of(AuditEvent $event): string
    {
        return rtrim(strtr(base64_encode(json_encode([$event->created_at->format($event->getDateFormat()), $event->id], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * @throws InvalidArgumentException si le curseur n'a pas la forme produite par `of()`
     */
    public static function decode(string $cursor): self
    {
        $json = strlen($cursor) <= 200 ? base64_decode(strtr($cursor, '-_', '+/'), true) : false;
        $parts = $json === false ? null : json_decode($json, true);

        if (
            ! is_array($parts) || count($parts) !== 2 || ! array_is_list($parts)
            || ! is_string($parts[0]) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d{1,6})?$/', $parts[0]) !== 1
            || ! is_string($parts[1]) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $parts[1]) !== 1
        ) {
            throw new InvalidArgumentException('Invalid audit log cursor.');
        }

        return new self($parts[0], $parts[1]);
    }
}
