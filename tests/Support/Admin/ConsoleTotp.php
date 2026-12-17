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
     * Session de `admin.` ouverte comme après un défi réussi : à passer à `actingAs($user, 'admin')->withSession(...)`.
     *
     * @return array<string, bool>
     */
    public static function verifiedSession(): array
    {
        return [AdminTotpController::VERIFIED => true];
    }

    public static function totp(): AdminTotp
    {
        return app(AdminTotp::class);
    }
}
