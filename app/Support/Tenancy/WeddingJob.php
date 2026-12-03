<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * Un job qui touche des données d'un mariage (S6). Il porte le `wedding_id` du mariage qui l'a expédié et s'exécute
 * dans ce contexte, posé puis vidé par `RestoreWeddingContext`. Un job sans `wedding_id` échoue.
 *
 * À utiliser avec le trait `CarriesWeddingId` (appeler `captureWedding()` dans le constructeur). Tout job de
 * `app/Domains` qui implémente `ShouldQueue` doit l'implémenter : test d'architecture.
 */
interface WeddingJob
{
    /** Mariage d'origine, `null` si le job n'en porte pas (il échouera alors à l'exécution). */
    public function weddingId(): ?string;

    /**
     * Middlewares du job : ils doivent commencer par `RestoreWeddingContext`.
     *
     * @return list<object>
     */
    public function middleware(): array;
}
