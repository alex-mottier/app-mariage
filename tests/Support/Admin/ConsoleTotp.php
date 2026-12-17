<?php

declare(strict_types=1);

namespace Tests\Support\Admin;

use App\Auth\AdminTotp;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Models\AdminTotpCredential;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

/**
 * Aides de test du code à deux étapes de la console (23a1) : activer un compte, produire un code juste, ouvrir une session.
 */
final class ConsoleTotp
{
    /** Active le code d'un compte et renvoie son secret. */
    public static function enrol(User $user): string
    {
        $secret = (new Google2FA)->generateSecretKey();

        $credential = new AdminTotpCredential;
        $credential->user_id = $user->id;
        $credential->secret = $secret;
        $credential->confirmed_at = now();
        $credential->save();

        return $secret;
    }

    public static function code(string $secret): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    /**
     * Session de `admin.` ouverte comme après un défi réussi (23a2 : avec l'empreinte du mot de passe et du code, et les
     * horodatages) : à passer à `actingAs($user, 'admin')->withSession(...)`, après `enrol()`.
     *
     * @return array<string, bool|int|string>
     */
    public static function verifiedSession(User $user): array
    {
        return [
            AdminTotpController::VERIFIED => true,
            AdminTotpController::FINGERPRINT => self::totp()->sessionFingerprint($user),
            AdminTotpController::OPENED_AT => now()->getTimestamp(),
            AdminTotpController::LAST_ACTIVITY => now()->getTimestamp(),
        ];
    }

    public static function totp(): AdminTotp
    {
        return app(AdminTotp::class);
    }
}
