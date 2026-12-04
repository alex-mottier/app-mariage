<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

/**
 * Lecture de texte (S9, S11) : un « gate global » ouvrirait tous les mariages, admin de la plateforme compris.
 * Interdits : `before`/`after` appelés sur le Gate, quelle que soit la façon de l'atteindre (`Gate::`, `app('gate')`,
 * `app['gate']`, `resolve('gate')`, `Gate::class`, contrat `Gate`), et une méthode `before`/`after` dans une classe `*Policy`
 * (le contournement classique : `return true` pour un administrateur).
 */
final class GlobalGateRules
{
    /** @return bool le code atteint le Gate et y enregistre un `before`/`after` */
    public static function registersGlobalGate(string $source): bool
    {
        return preg_match('/gate/i', $source) === 1
            && preg_match('/(?:::|->)\s*(?:before|after)\s*\(/i', $source) === 1;
    }

    /** @return bool le fichier est une Policy qui déclare `before` ou `after` */
    public static function policyDeclaresBeforeOrAfter(string $path, string $source): bool
    {
        return preg_match('/Policy\.php$/', $path) === 1
            && preg_match('/function\s+(?:before|after)\s*\(/i', $source) === 1;
    }
}
