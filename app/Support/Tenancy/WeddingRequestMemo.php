<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;

/**
 * Mémoire d'une requête (ou d'un job) pour un résultat qui dépend du mariage courant (S6). Liée en `scoped`
 * (`AppServiceProvider`) : Octane la réinitialise à chaque requête et à chaque job, rien ne survit dans le worker. La clé
 * est toujours préfixée par l'identifiant du mariage du contexte (fail-closed : sans contexte, `MissingWeddingContext`),
 * donc un résultat calculé dans un mariage n'est jamais rendu dans un autre.
 *
 * Aucune propriété `static` ; ce n'est pas un cache partagé (`WeddingCache` sert à cela).
 */
final class WeddingRequestMemo
{
    /** @var array<string, mixed> */
    private array $values = [];

    public function __construct(private readonly WeddingContext $context) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public function remember(string $key, Closure $compute): mixed
    {
        $scoped = $this->context->id().'|'.$key;

        if (! array_key_exists($scoped, $this->values)) {
            $this->values[$scoped] = $compute();
        }

        /** @var T */
        return $this->values[$scoped];
    }

    /** Oublie tout ce qui a été gardé (une Action qui vient d'écrire des données qu'on a pu mémoriser). */
    public function forget(): void
    {
        $this->values = [];
    }
}
