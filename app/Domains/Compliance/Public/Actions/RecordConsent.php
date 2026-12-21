<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Public\Actions;

use App\Domains\Compliance\Internal\Consent;
use App\Domains\Compliance\Public\Exceptions\ConsentTextStale;
use App\Domains\Compliance\Public\Queries\ShowConsentText;

/**
 * Action (34b1, S12) : écrit la preuve qu'une personne a accepté une version d'un texte (`consents`, immuable). L'identifiant
 * de version transmis par l'écran est **revalidé ici** contre la version en vigueur de la finalité : une version périmée
 * (ou inconnue, ou d'une autre finalité) lève `ConsentTextStale` et rien n'est écrit (m379). La personne est celle du
 * mariage du contexte (clé composite en base).
 *
 * @throws ConsentTextStale
 */
final readonly class RecordConsent
{
    public function __construct(private ShowConsentText $show) {}

    public function __invoke(string $personId, string $purpose, string $consentTextId): void
    {
        if (($this->show)($purpose)?->id !== $consentTextId) {
            throw new ConsentTextStale($purpose);
        }

        $consent = new Consent;
        $consent->forceFill(['person_id' => $personId, 'consent_text_id' => $consentTextId, 'given_at' => now()])->save();
    }
}
