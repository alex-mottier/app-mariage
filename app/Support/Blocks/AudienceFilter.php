<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use App\Support\Tenancy\WeddingContext;
use App\Support\Tenancy\WeddingContextMismatch;

/**
 * Décide, côté serveur, si un bloc est visible pour un visiteur (S8). Appelé AVANT la construction des props : un bloc
 * refusé n'existe plus ni dans le HTML ni dans `data-page`. Refus par défaut : audience inconnue ou mal formée = caché.
 */
final readonly class AudienceFilter
{
    public function __construct(private WeddingContext $context) {}

    /** @param  array<string, mixed>  $audience  `{ kind, groups: [{ groupId }] }` d'un bloc validé */
    public function allows(array $audience, ?GuestViewer $viewer): bool
    {
        if ($viewer !== null && $viewer->weddingId !== $this->context->id()) {
            throw WeddingContextMismatch::forContextChange($viewer->weddingId, $this->context->id());
        }

        $kind = $audience['kind'] ?? null;

        return match ($kind) {
            'public' => true,
            'guests' => $viewer !== null,
            'groups' => $viewer !== null && array_intersect($this->groupIds($audience), $viewer->groupIds) !== [],
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $audience
     * @return list<string>
     */
    private function groupIds(array $audience): array
    {
        $groups = $audience['groups'] ?? [];
        $ids = [];

        foreach (is_array($groups) ? $groups : [] as $group) {
            if (is_array($group) && is_string($group['groupId'] ?? null)) {
                $ids[] = $group['groupId'];
            }
        }

        return $ids;
    }
}
