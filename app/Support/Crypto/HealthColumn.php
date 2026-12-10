<?php

declare(strict_types=1);

namespace App\Support\Crypto;

use Illuminate\Database\Eloquent\Model;

/**
 * Une colonne de santé chiffrée, rechiffrable par `health:reencrypt`. Chaque domaine qui stocke de la santé fournit sa source
 * (déclarée dans `config/health.php`, `sources`) et y parcourt ses mariages comme le veut l'isolation (`WeddingContext::run`).
 */
interface HealthColumn
{
    /** Nom lisible, pour le compte rendu de la commande (jamais une valeur). */
    public function label(): string;

    /**
     * Colonnes chiffrées couvertes par cette source, par modèle : `[Person::class => ['allergies']]`. Le test d'architecture
     * exige que toute colonne castée en `HealthEncrypted` soit ici (sinon `health:reencrypt` la saute et la rotation la perd).
     *
     * @return array<class-string<Model>, list<string>>
     */
    public function columns(): array;

    /**
     * Réécrit avec la clé courante toute valeur qui dépend d'une ancienne clé ; renvoie le nombre de valeurs réécrites.
     */
    public function reencrypt(HealthEncrypter $encrypter): int;
}
