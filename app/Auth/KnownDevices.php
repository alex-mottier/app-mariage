<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\KnownDevice;
use App\Models\User;
use Illuminate\Contracts\Cookie\QueueingFactory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Appareils déjà vus d'un compte (tâche 23c1, S19). Un navigateur est reconnu par un cookie aléatoire (`__Host-`,
 * chiffré par l'application, `HttpOnly`) ; seule l'empreinte SHA-256 du jeton est gardée en base, par compte. Un même
 * navigateur garde son jeton d'un compte à l'autre : il est « connu » pour chaque compte qui s'y est déjà connecté.
 */
final readonly class KnownDevices
{
    public const string COOKIE = '__Host-known-device';

    /** 400 jours : la durée maximale qu'acceptent les navigateurs ; prolongée à chaque connexion. */
    private const int LIFETIME_MINUTES = 400 * 24 * 60;

    public function __construct(private QueueingFactory $cookies) {}

    /**
     * Vrai si ce navigateur était déjà connu pour ce compte. Sinon, il est retenu (et le sera aux connexions suivantes).
     * Le cookie est reposé dans tous les cas : un jeton absent ou mal formé est remplacé par un neuf.
     */
    public function recognize(User $user, Request $request): bool
    {
        $token = $this->cookies->queued(self::COOKIE)?->getValue() ?? $request->cookie(self::COOKIE);
        if (! is_string($token) || preg_match('/\A[A-Za-z0-9]{40}\z/', $token) !== 1) {
            $token = Str::random(40);
        }

        $this->cookies->queue($this->cookies->make(self::COOKIE, $token, self::LIFETIME_MINUTES, '/', null, true, true, false, 'lax'));

        return $this->remember($user, $token);
    }

    /**
     * Retient l'appareil de jeton `$token` pour ce compte ; vrai s'il l'était déjà. Idempotent (aussi utilisé par le
     * seeder de démonstration).
     */
    public function remember(User $user, #[\SensitiveParameter] string $token): bool
    {
        $hash = hash('sha256', $token);
        $device = KnownDevice::query()->where('user_id', $user->id)->where('token_hash', $hash)->first();
        if ($device !== null) {
            $device->forceFill(['last_seen_at' => now()])->save();

            return true;
        }

        try {
            (new KnownDevice)->forceFill(['user_id' => $user->id, 'token_hash' => $hash, 'last_seen_at' => now()])->save();
        } catch (UniqueConstraintViolationException) {
            return true; // deux connexions simultanées du même navigateur : l'autre l'a retenu
        }

        return false;
    }
}
