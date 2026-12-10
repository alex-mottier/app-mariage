<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Le foyer reconnu sur le site d'un mariage (S3) : ce que la session garde, rien d'autre. Ni compte, ni mot de passe, ni
 * jeton « se souvenir de moi » : le garde `guest` n'a pas de fournisseur d'utilisateurs.
 */
final readonly class GuestHousehold implements Authenticatable
{
    public function __construct(public string $householdId, public string $weddingId, public string $linkId) {}

    public function getAuthIdentifierName(): string
    {
        return 'household_id';
    }

    public function getAuthIdentifier(): string
    {
        return $this->householdId;
    }

    public function getAuthPasswordName(): string
    {
        return '';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): string
    {
        return '';
    }

    public function setRememberToken($value): void {}

    public function getRememberTokenName(): string
    {
        return '';
    }
}
