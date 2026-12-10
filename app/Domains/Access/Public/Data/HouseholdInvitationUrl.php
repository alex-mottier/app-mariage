<?php

declare(strict_types=1);

namespace App\Domains\Access\Public\Data;

use SensitiveParameter;

/**
 * L'adresse complète du lien actif d'un foyer (jeton compris : S2). Objet de passage entre `ListActiveInvitationUrls` et le
 * PDF des QR (tâche 29) : jamais un DTO de page, jamais sérialisé ni journalisé ; `__debugInfo` masque l'adresse.
 */
final readonly class HouseholdInvitationUrl
{
    public function __construct(public string $householdId, #[SensitiveParameter] public string $url) {}

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['householdId' => $this->householdId, 'url' => '[hidden]'];
    }
}
