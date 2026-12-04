<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * Fournisseur Eloquent pour des comptes à clé UUID. Un identifiant qui n'est pas un UUID (ancien cookie « se souvenir
 * de moi » ou jeton de session contenant l'ancien id entier) ne désigne aucun compte : on répond « inconnu » sans
 * interroger la base, car Postgres rejetterait la comparaison avec une colonne `uuid` (erreur 22P02, donc un 500).
 */
final class UuidUserProvider extends EloquentUserProvider
{
    /**
     * @param  mixed  $identifier
     */
    #[\Override]
    public function retrieveById($identifier): ?Authenticatable
    {
        return $this->isUuid($identifier) ? parent::retrieveById($identifier) : null;
    }

    /**
     * @param  mixed  $identifier
     * @param  string  $token
     */
    #[\Override]
    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return $this->isUuid($identifier) ? parent::retrieveByToken($identifier, $token) : null;
    }

    private function isUuid(mixed $identifier): bool
    {
        return is_string($identifier) && Str::isUuid($identifier);
    }
}
