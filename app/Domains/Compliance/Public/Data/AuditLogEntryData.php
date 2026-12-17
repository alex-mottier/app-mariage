<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Data;

use App\Domains\Compliance\Public\AuditAction;
use Spatie\LaravelData\Data;

/**
 * Ligne du journal d'audit pour l'écran de lecture (S8, S12) : des libellés déjà résolus côté serveur, jamais un identifiant
 * de compte ni de personne, ni une adresse e-mail, ni le `meta` brut. Seuls un nom d'affichage (compte, personne, foyer,
 * groupe), la permission et les valeurs de la liste blanche de `AuditAction::metaSchema()` sortent ; aucune donnée de santé
 * n'est lue. `actorName` est nul pour l'équipe de la plateforme (S11, jamais nommée) et pour un compte supprimé ; `subjectName`
 * est nul quand le sujet est supprimé, sans nom (export) ou hors du mariage.
 */
final class AuditLogEntryData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly AuditAction $action,
        public readonly ?string $actorName,
        public readonly bool $byPlatformAdmin,
        public readonly ?string $subjectType,
        public readonly ?string $subjectName,
        public readonly ?string $personName,
        public readonly ?string $permission,
        public readonly ?string $rule,
        public readonly ?int $count,
        public readonly ?bool $allowed,
        public readonly string $createdAt,
    ) {}
}
