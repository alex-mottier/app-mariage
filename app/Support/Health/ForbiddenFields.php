<?php

declare(strict_types=1);

namespace App\Support\Health;

/**
 * Champs de santé (34b2, S12) qu'une requête peut porter : ils ne sortent jamais du corps de la requête vers la session
 * (`dontFlash`), un journal ou un suivi d'erreurs. Une seule liste, lue par `bootstrap/app.php` ; tout futur rapporteur
 * d'erreurs retire ces clés (avec `redact`) avant d'envoyer une requête.
 */
final class ForbiddenFields
{
    /** @var list<string> */
    public const array BODY = ['health', 'allergies', 'consent', 'consentTextId', 'onBehalfConsent', 'onBehalfTextId'];

    /**
     * @param  array<array-key, mixed>  $body
     * @return array<array-key, mixed>
     */
    public static function redact(array $body): array
    {
        return array_diff_key($body, array_flip(self::BODY));
    }
}
