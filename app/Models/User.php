<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property string $id UUIDv7
 * @property bool $is_platform_admin Jamais assignable en masse (S11) ; n'ouvre aucun mariage.
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_platform_admin' => 'boolean',
        ];
    }

    /**
     * m26 (23c1) : un job resté en file avant le passage aux UUID porte l'ancien id entier du compte. Postgres rejetterait
     * sa comparaison avec la colonne `uuid` (erreur 22P02, job en échec à chaque reprise) : un id qui n'est pas un UUID
     * ne désigne aucun compte, comme dans `UuidUserProvider`. Le job se termine alors comme pour un compte supprimé.
     *
     * @param  array<int, mixed>|mixed  $ids
     * @return Builder<static>
     */
    #[\Override]
    public function newQueryForRestoration($ids): Builder
    {
        $uuids = array_values(array_filter(Arr::wrap($ids), static fn (mixed $id): bool => is_string($id) && Str::isUuid($id)));

        return $this->newQueryWithoutScopes()->whereKey($uuids);
    }
}
