<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use Illuminate\Contracts\Config\Repository;

/**
 * Publie les textes de `config/compliance.php` (`consent_texts`) : une nouvelle version par texte modifié, rien pour un
 * texte inchangé. Appelée par la commande `compliance:sync-consent-texts` (déploiement) et par le seeder de démo.
 */
final readonly class SyncConsentTexts
{
    public function __construct(private Repository $config, private PublishConsentText $publish) {}

    /**
     * @return int Nombre de textes configurés
     */
    public function __invoke(): int
    {
        /** @var array<string, string> $texts */
        $texts = $this->config->get('compliance.consent_texts', []);

        foreach ($texts as $purpose => $body) {
            ($this->publish)($purpose, $body);
        }

        return count($texts);
    }
}
